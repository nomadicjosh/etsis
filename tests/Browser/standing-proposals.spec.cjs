const { test, expect } = require('@playwright/test');
const { fixture, policy, standing, band, reflow, id } = require('./support/standing-proposal-fixture.cjs');

test('institutional policy keeps its draft while choosing definitions, then reviews and publishes exact GPA floors', async ({ page }) => {
    const state = await fixture(page);
    await policy(page);
    await expect(page.getByLabel('Enable default institutional GPA proposals', { exact: true })).not.toBeChecked();
    await page.getByLabel('Minimum institutional GPA credits', { exact: true }).fill('6.000');
    await band(page, 0);
    await page.getByLabel('Minimum institutional GPA credits', { exact: true }).fill('');
    await band(page, 1);
    await expect(page.getByLabel('Minimum institutional GPA credits', { exact: true })).toHaveValue('');
    await page.getByLabel('Minimum institutional GPA credits', { exact: true }).fill('6.000');
    await page.getByLabel('GPA floor', { exact: true }).nth(1).fill('2.000');
    await page.getByLabel('Enable default institutional GPA proposals', { exact: true }).check();
    await page.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional institutional approval.');
    await expect(page.getByLabel('Minimum institutional GPA credits', { exact: true })).toHaveValue('6.000');
    await page.getByRole('button', { name: 'Review proposal policy', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Review standing proposal policy', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Keep editing', exact: true }).click();
    await expect(page.getByLabel('GPA floor', { exact: true }).nth(1)).toHaveValue('2.000');
    await page.getByRole('button', { name: 'Review proposal policy', exact: true }).click();
    const publish = page.getByRole('button', { name: 'Publish proposal policy', exact: true });
    await expect(publish.locator('.bi')).toHaveCount(1);
    await publish.click();
    await expect(page.getByText('Standing proposal policy published.', { exact: true })).toBeVisible();
    expect(state.rules.bands.map(b => b.minimum_gpa_milli)).toEqual([0, 2000]);
    expect(state.rules.minimum_gpa_credits_milli).toBe(6000);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Add definition', exact: true })).toBeVisible();
    expect(state.requests.filter(r => r.path.includes('/proposal-policy/')).every(r => r.csrf === 'fictional-test-token')).toBe(true);
    expect(state.errors).toEqual([]);
});

test('policy conflicts preserve the draft and denied reviews clear private controls', async ({ page }) => {
    const state = await fixture(page);
    await policy(page);
    await page.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional unsaved reason.');
    state.failed = true;
    await page.getByRole('button', { name: 'Review proposal policy', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('The standing proposal policy changed');
    await page.getByRole('button', { name: 'Keep editing', exact: true }).click();
    await expect(page.getByLabel('Reason for policy publication', { exact: true })).toHaveValue('Fictional unsaved reason.');
    await page.getByLabel('Minimum institutional GPA credits', { exact: true }).fill('3.500');
    state.failed = false; state.version = 2;
    await page.getByRole('button', { name: 'Refresh policy version', exact: true }).click();
    await expect(page.getByLabel('Minimum institutional GPA credits', { exact: true })).toHaveValue('3.500');
    await expect(page.getByLabel('Reason for policy publication', { exact: true })).toHaveValue('Fictional unsaved reason.');
    state.denied = true;
    await page.getByRole('button', { name: 'Review proposal policy', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('Private workflow details have been cleared');
    await expect(page.getByLabel('Reason for policy publication', { exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

test('GPA proposal survives degree navigation, confirms a new period and exposes only curated history', async ({ page }) => {
    const state = await fixture(page);
    await standing(page);
    await page.getByRole('button', { name: 'Propose from current GPA', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Current institutional GPA proposal', exact: true })).toBeVisible();
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional reviewed GPA standing.');
    await page.getByRole('button', { name: 'Degree progress', exact: true }).click();
    await page.getByRole('button', { name: 'Back to academic standing', exact: true }).click();
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional reviewed GPA standing.');
    await expect(page.getByLabel('Effective from', { exact: true })).toHaveValue('2026-11-25');
    await page.getByLabel('Effective from', { exact: true }).fill('2026-11-24');
    await expect(page.getByText('This standing period starts before the GPA calculation.', { exact: false })).toBeVisible();
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Standing effective from: 2026-11-24');
    await page.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    expect(state.requests.find(r => r.path.endsWith('/standing/commit/')).data.proposal.token).toBe('fictional-proposal-proof');
    await page.getByRole('button', { name: 'Standing history', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Accepted GPA proposal evidence', exact: true })).toBeVisible();
    await expect(page.locator('#drawer-body')).toContainText('Calculated using current records on: 2026-11-25');
    await expect(page.locator('#drawer-body')).toContainText('Standing effective from: 2026-11-24');
    await expect(page.locator('#drawer-body')).toContainText('Policy scope was not recorded in this earlier decision.');
    await expect(page.locator('#drawer-body Good')).toHaveCount(0);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(state.errors).toEqual([]);
});

test('a GPA proposal for a different pursuit clears the draft before a standing period can be edited', async ({ page }) => {
    const state = await fixture(page);
    await standing(page);
    state.damage = { stage: 'calculate', change: result => { result.pursuit_id = id(999); } };
    await page.getByRole('button', { name: 'Propose from current GPA', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Private');
    await expect(page.getByLabel('Effective from', { exact: true })).toHaveCount(0);
    expect(state.requests.some(r => r.path.endsWith('/standing/commit/'))).toBe(false);
});

test('a rejected standing review retains its proposal and can explicitly switch to manual review', async ({ page }) => {
    const state = await fixture(page);
    await standing(page);
    await page.getByRole('button', { name: 'Propose from current GPA', exact: true }).click();
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional source review.');
    state.failed = true;
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional source review.');
    await expect(page.getByRole('heading', { name: 'Current institutional GPA proposal', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Use manual review instead', exact: true }).click();
    await expect(page.locator('#drawer-body').getByRole('status').filter({ hasText: 'manual standing review' })).toBeVisible();
    state.failed = false;
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    expect(state.requests.find(r => r.path.endsWith('/standing/commit/')).data.proposal).toBeNull();
    expect(state.errors).toEqual([]);
});

test('policy and proposal controls reflow with keyboard access at 320px and 200% text size', async ({ page }) => {
    const state = await fixture(page);
    await page.setViewportSize({ width: 320, height: 900 });
    await policy(page);
    const enabled = page.getByLabel('Enable default institutional GPA proposals', { exact: true });
    await enabled.focus(); await page.keyboard.press('Space');
    await expect(enabled).toBeChecked();
    await reflow(page);
    await page.screenshot({ path: '/tmp/etsis-standing-policy-phone.png' });
    await standing(page);
    await page.getByRole('button', { name: 'Propose from current GPA', exact: true }).click();
    await reflow(page);
    await page.screenshot({ path: '/tmp/etsis-standing-proposal-phone.png' });
    await page.setViewportSize({ width: 640, height: 900 });
    await page.evaluate(() => { document.body.style.zoom = '2'; });
    await reflow(page);
    expect(state.errors).toEqual([]);
});


test('program and level editors preserve drafts and publish independent bands with the default disabled', async ({ page }) => {
    const state = await fixture(page);
    await policy(page);
    await page.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional scoped publication.');
    await page.getByRole('button', { name: 'Add program policy', exact: true }).click();
    await page.getByRole('button', { name: 'Use this policy target', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Program policy · ARTS.UG · Fictional <Arts>', exact: true })).toBeVisible();
    await page.getByLabel('GPA basis', { exact: true }).selectOption('term');
    await page.getByLabel('Minimum institutional GPA credits', { exact: true }).fill('6.500');
    await band(page, 0);
    await expect(page.getByLabel('Minimum institutional GPA credits', { exact: true })).toHaveValue('6.500');
    state.targets.program[0].title = 'Fictional renamed program';
    await page.getByRole('button', { name: 'Re-select policy target', exact: true }).click();
    await page.getByRole('button', { name: 'Use this policy target', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Program policy · ARTS.UG · Fictional renamed program', exact: true })).toBeVisible();
    await expect(page.getByLabel('Minimum institutional GPA credits', { exact: true })).toHaveValue('6.500');
    await page.getByRole('button', { name: 'Back to proposal policy', exact: true }).first().click();
    await expect(page.getByLabel('Reason for policy publication', { exact: true })).toHaveValue('Fictional scoped publication.');
    // Choosing the same identity opens its existing draft instead of duplicating an override.
    await page.getByRole('button', { name: 'Add program policy', exact: true }).click();
    await page.getByRole('button', { name: 'Use this policy target', exact: true }).click();
    await expect(page.getByLabel('Minimum institutional GPA credits', { exact: true })).toHaveValue('6.500');
    await page.getByRole('button', { name: 'Back to proposal policy', exact: true }).first().click();
    await expect(page.getByRole('button', { name: 'Edit standing policy override', exact: true })).toHaveCount(1);
    await page.getByRole('button', { name: 'Add academic-level policy', exact: true }).click();
    await page.getByRole('button', { name: 'Use this policy target', exact: true }).click();
    await page.getByLabel('Enable GPA proposals for this override', { exact: true }).uncheck();
    await page.getByRole('button', { name: 'Back to proposal policy', exact: true }).first().click();
    await page.getByRole('button', { name: 'Review proposal policy', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Review standing proposal policy', exact: true })).toBeVisible();
    await expect(page.locator('#drawer-body summary')).toHaveCount(2);
    await page.locator('#drawer-body summary').first().click();
    await expect(page.locator('#drawer-body')).toContainText('6.500');
    await page.getByRole('button', { name: 'Publish proposal policy', exact: true }).click();
    expect(state.rules.enabled).toBe(false);
    expect(state.rules.overrides.map(o => o.kind)).toEqual(['program', 'academic_level']);
    expect(state.rules.overrides[0].target.title).toBe('Fictional renamed program');
    expect(state.rules.overrides[0].rules.minimum_gpa_credits_milli).toBe(6500);
    expect(state.rules.overrides[0].rules.gpa_basis).toBe('term');
    expect(state.rules.gpa_basis).toBe('cumulative');
    expect(state.rules.overrides[0].rules.bands[0].minimum_gpa_milli).toBe(0);
    expect(state.rules.overrides[1].rules.enabled).toBe(false);
    await expect(page.locator('#drawer-body Arts')).toHaveCount(0);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(state.errors).toEqual([]);
});

test('target search and paging retain unfinished defaults and reason and denial clears nested controls', async ({ page }) => {
    const state = await fixture(page);
    state.targets.program = Array.from({ length: 23 }, (_, n) => ({ id: id(100 + n), code: `P.${n}`, title: `Fictional program ${n}`, active: true }));
    await policy(page);
    await page.getByLabel('Minimum institutional GPA credits', { exact: true }).fill('');
    await page.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional private draft.');
    await page.getByRole('button', { name: 'Add program policy', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Use this policy target', exact: true })).toHaveCount(20);
    await page.getByRole('button', { name: 'More policy targets', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Use this policy target', exact: true })).toHaveCount(3);
    await page.getByRole('button', { name: 'Previous policy targets', exact: true }).click();
    await page.getByLabel('Find a program or academic level', { exact: true }).fill('P.22');
    await page.getByRole('button', { name: 'Search policy targets', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Use this policy target', exact: true })).toHaveCount(1);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByLabel('Minimum institutional GPA credits', { exact: true })).toHaveValue('');
    await expect(page.getByLabel('Reason for policy publication', { exact: true })).toHaveValue('Fictional private draft.');
    state.denied = true;
    await page.getByRole('button', { name: 'Add academic-level policy', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('Private workflow details have been cleared');
    await expect(page.locator('#drawer-body input,#drawer-body textarea')).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

test('nested override controls and review reflow at 320px and 200% with keyboard access', async ({ page }) => {
    const state = await fixture(page);
    await page.setViewportSize({ width: 320, height: 900 });
    await policy(page);
    await page.getByRole('button', { name: 'Add academic-level policy', exact: true }).click();
    await reflow(page);
    await page.getByRole('button', { name: 'Use this policy target', exact: true }).click();
    const enabled = page.getByLabel('Enable GPA proposals for this override', { exact: true });
    await enabled.focus(); await page.keyboard.press('Space');
    await expect(enabled).not.toBeChecked();
    await reflow(page);
    await page.screenshot({ path: '/tmp/etsis-standing-override-phone.png' });
    await page.getByRole('button', { name: 'Back to proposal policy', exact: true }).first().click();
    await page.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional accessible scope.');
    await page.getByRole('button', { name: 'Review proposal policy', exact: true }).click();
    await page.locator('#drawer-body summary').focus(); await page.keyboard.press('Enter');
    await expect(page.locator('#drawer-body details')).toHaveAttribute('open', '');
    await reflow(page);
    await page.setViewportSize({ width: 640, height: 900 });
    await page.evaluate(() => { document.body.style.zoom = '2'; });
    await reflow(page);
    expect(state.errors).toEqual([]);
});

test('a standing policy picker clears the draft after a reply for another target type', async ({ page }) => {
    const state = await fixture(page);
    await policy(page);
    await page.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional private draft.');
    await page.route('**/proposal-policy/targets/', route => route.fulfill({
        json: { kind: 'academic_level', search: '', after: null, items: [], next_after: null },
    }), { times: 1 });
    await page.getByRole('button', { name: 'Add program policy', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('Private workflow details have been cleared');
    await expect(page.getByLabel('Reason for policy publication', { exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});


test('proposal and history show the accepted level labels without substituting a newer policy', async ({ page }) => {
    const state = await fixture(page);
    const scope = { kind: 'academic_level', code: 'UG', title: 'Fictional undergraduate' };
    state.proposalScope = scope;
    await standing(page);
    await page.getByRole('button', { name: 'Propose from current GPA', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Academic-level policy · UG · Fictional undergraduate');
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional retained level.');
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    state.historyScope = scope;
    state.proposalScope = { kind: 'academic_level', code: 'GR', title: 'Fictional graduate' };
    state.version = 2;
    await page.getByRole('button', { name: 'Standing history', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Academic-level policy · UG · Fictional undergraduate');
    await expect(page.locator('#drawer-body')).not.toContainText('Fictional graduate');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(state.errors).toEqual([]);
});


test('term selection pages and searches without losing the draft and retains term evidence on confirmation', async ({ page }) => {
    const state = await fixture(page); state.termRequired = true;
    await standing(page);
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional selected-term assessment.');
    await page.getByRole('button', { name: 'Propose from current GPA', exact: true }).click();
    await expect(page.locator('#drawer-body [role=status]').filter({ hasText: 'Standing evidence changed or is incomplete' })).toBeVisible();
    await page.getByRole('button', { name: 'Choose proposal term', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Use this posting term', exact: true })).toHaveCount(20);
    await page.getByRole('button', { name: 'More posting terms', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Use this posting term', exact: true })).toHaveCount(3);
    await page.getByRole('button', { name: 'Previous posting terms', exact: true }).click();
    await page.getByLabel('Find a posting term', { exact: true }).fill('TERM.22');
    await page.getByRole('button', { name: 'Search posting terms', exact: true }).click();
    await page.getByRole('button', { name: 'Use this posting term', exact: true }).click();
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional selected-term assessment.');
    await page.getByRole('button', { name: 'Propose from current GPA', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Current institutional GPA in a selected posting term');
    await expect(page.locator('#drawer-body')).toContainText('TERM.22');
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    expect(state.requests.find(r => r.path.endsWith('/standing/commit/')).data.proposal.term_id).toBe(id(222));
    await page.getByRole('button', { name: 'Standing history', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('TERM.22');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(state.errors).toEqual([]);
});

test('changing a proposal term replaces the pending proposed row while keeping dates and reason', async ({ page }) => {
    const state = await fixture(page); state.termRequired = true;
    await standing(page);
    await page.getByRole('button', { name: 'Choose proposal term', exact: true }).click();
    await page.getByRole('button', { name: 'Use this posting term', exact: true }).first().click();
    await page.getByRole('button', { name: 'Propose from current GPA', exact: true }).click();
    await page.getByLabel('Effective from', { exact: true }).fill('2026-11-26');
    await page.getByLabel('Policy reference (optional)', { exact: true }).fill('Fictional retained dates.');
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional retained reason.');
    await page.getByRole('button', { name: 'Choose proposal term', exact: true }).click();
    await page.getByRole('button', { name: 'Use this posting term', exact: true }).nth(1).click();
    await expect(page.getByRole('heading', { name: 'Current institutional GPA proposal', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Propose from current GPA', exact: true }).click();
    await expect(page.getByLabel('Effective from', { exact: true })).toHaveCount(1);
    await expect(page.getByLabel('Effective from', { exact: true })).toHaveValue('2026-11-26');
    await expect(page.getByLabel('Policy reference (optional)', { exact: true })).toHaveValue('Fictional retained dates.');
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional retained reason.');
    await page.getByRole('button', { name: 'Clear proposal term', exact: true }).click();
    await expect(page.getByLabel('Effective from', { exact: true })).toHaveCount(0);
    state.termsDenied = true;
    await page.getByRole('button', { name: 'Choose proposal term', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    await expect(page.locator('#drawer-body input,#drawer-body textarea')).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

test('GPA basis and posting-term controls support keyboard input and narrow enlarged screens', async ({ page }) => {
    const state = await fixture(page);
    await page.setViewportSize({ width: 320, height: 900 });
    await policy(page);
    await page.getByLabel('GPA basis', { exact: true }).selectOption('term');
    await reflow(page);
    await page.screenshot({ path: '/tmp/etsis-standing-term-policy-phone.png' });
    await standing(page);
    await page.getByRole('button', { name: 'Choose proposal term', exact: true }).click();
    await reflow(page);
    const use = page.getByRole('button', { name: 'Use this posting term', exact: true }).first();
    await use.focus(); await use.press('Enter');
    await page.getByRole('button', { name: 'Propose from current GPA', exact: true }).click();
    await page.setViewportSize({ width: 640, height: 900 });
    await page.evaluate(() => { document.body.style.zoom = '2'; });
    await reflow(page);
    await page.screenshot({ path: '/tmp/etsis-standing-term-proposal-phone.png' });
    expect(state.errors).toEqual([]);
});

test('recorded-load policy controls preserve their own bounds through review and publication', async ({ page }) => {
    const state = await fixture(page); await policy(page);
    await page.getByLabel('Require a selected load determination', { exact: true }).check();
    await page.getByLabel('Minimum registered credits (inclusive)', { exact: true }).fill('12.000');
    await page.getByLabel('Maximum registered credits (optional, inclusive)', { exact: true }).fill('18.000');
    await page.getByLabel('Required load classification code (optional)', { exact: true }).fill('FULL');
    await page.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional load requirement.');
    await page.getByRole('button', { name: 'Review proposal policy', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('12.000');
    await page.getByRole('button', { name: 'Publish proposal policy', exact: true }).click();
    expect(state.rules.load_requirement).toEqual({ minimum_credits_milli: 12000, maximum_credits_milli: 18000, classification_code: 'FULL' });
    await page.getByRole('button', { name: 'Review current standing policy', exact: true }).click();
    await expect(page.getByLabel('Required load classification code (optional)', { exact: true })).toHaveValue('FULL');
    await page.setViewportSize({ width: 320, height: 812 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' }); await reflow(page);
    expect(state.errors).toEqual([]);
});

async function selectLoad(page) {
    await page.getByRole('button', { name: 'Choose recorded load determination', exact: true }).click();
    await page.getByRole('button', { name: 'Use this posting term', exact: true }).first().click();
    await page.getByRole('button', { name: 'More determinations', exact: true }).click();
    await page.getByRole('button', { name: 'Use this determination', exact: true }).last().click();
}

test('selected recorded load pages and returns with standing drafts, then stays in accepted evidence', async ({ page }) => {
    const state = await fixture(page); await standing(page);
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional retained load decision.');
    await selectLoad(page);
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional retained load decision.');
    await page.getByRole('button', { name: 'Propose from current GPA', exact: true }).click();
    const request = state.requests.filter(r => r.path.endsWith('/standing/propose/')).at(-1);
    expect(request.data.load_id).toBe(id(400));
    state.failed = true;
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional retained load decision.');
    await expect(page.locator('#drawer-body')).toContainText('Fictional full time');
    state.failed = false;
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    await page.getByRole('button', { name: 'Standing history', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional full time');
    await page.setViewportSize({ width: 320, height: 812 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' }); await reflow(page);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(state.errors).toEqual([]);
});

test('lost load authority clears the selected evidence and standing draft before another review', async ({ page }) => {
    const state = await fixture(page); await standing(page); await selectLoad(page);
    await page.getByRole('button', { name: 'Propose from current GPA', exact: true }).click();
    await page.getByLabel('Reason for change', { exact: true }).fill('Private fictional load draft.');
    state.loadDenied = true;
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Reopen academic standing', exact: true })).toBeVisible();
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText('Fictional full time');
    expect(state.requests.some(r => r.path.endsWith('/standing/commit/'))).toBe(false);
    expect(state.errors).toEqual([]);
});

test('late load history cannot restore choices after closing the standing task', async ({ page }) => {
    const state = await fixture(page); await standing(page);
    let signal, release;
    const arrived = new Promise(resolve => { signal = resolve; });
    const gate = new Promise(resolve => { release = resolve; });
    await page.route('**/load/determinations/', async route => {
        signal(); await gate;
        await route.fulfill({ json: { items: [{ id: id(999), term: { code: 'Private late term' }, as_of_date: '2026-05-01', credits_milli: 3000,
            classification: { code: 'LATE', label: 'Private late classification' } }], next_after: null } });
    });
    await page.getByRole('button', { name: 'Choose recorded load determination', exact: true }).click();
    await page.getByRole('button', { name: 'Use this posting term', exact: true }).first().click();
    await arrived;
    await page.getByRole('button', { name: 'Close record', exact: true }).click(); release();
    await page.waitForTimeout(50);
    await expect(page.locator('body')).not.toContainText('Private late classification');
    expect(state.requests.some(r => r.path.endsWith('/standing/commit/'))).toBe(false);
    expect(state.errors).toEqual([]);
});
