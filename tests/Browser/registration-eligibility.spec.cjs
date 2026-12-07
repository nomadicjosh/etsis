const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const {fixture,sectionPolicy,id}=require('./support/registration-eligibility-fixture.cjs');

async function noOverflow(page) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)).toBe(true);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
}

test('section policy retains selections, requires explicit clearing and preserves record navigation', async ({ page }) => {
    const state = await fixture(page);
    await sectionPolicy(page);
    await page.getByLabel('ARTS.UG — Fictional <Arts>', { exact: true }).check();
    await page.getByRole('button', { name: 'Save eligible programs', exact: true }).click();
    await expect(page.getByText('Program eligibility draft saved.', { exact: false })).toBeVisible();
    expect(state.saved).toEqual([id(11)]);
    await expect(page.locator('#drawer-body script')).toHaveCount(0);
    await page.getByRole('button', { name: 'Remove program: ARTS.UG', exact: true }).click();
    await page.getByRole('button', { name: 'Save eligible programs', exact: true }).click();
    await expect.poll(() => state.saved.length).toBe(0);
    expect(state.requests.filter(r => r.path.endsWith('/eligible-programs/save/')).every(r => r.csrf === 'fictional-test-token')).toBe(true);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Published section details', exact: true })).toBeVisible();
    expect(state.errors).toEqual([]);
});

test('section policy preserves stale choices and clears private controls after denied reload', async ({ page }) => {
    const state = await fixture(page);
    await sectionPolicy(page);
    await page.getByLabel('ARTS.UG — Fictional <Arts>', { exact: true }).check();
    await page.getByLabel('Require program cohort to include the section campus', { exact: true }).check();
    state.failure = 409;
    await page.getByRole('button', { name: 'Save eligible programs', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Compare current settings before saving again');
    await expect(page.getByLabel('ARTS.UG — Fictional <Arts>', { exact: true })).toBeChecked();
    await expect(page.getByLabel('Require program cohort to include the section campus', { exact: true })).toBeChecked();
    state.deny = true;
    await page.getByRole('button', { name: 'Compare current eligibility settings', exact: true }).click();
    await expect(page.getByText('Private workflow details have been cleared', { exact:false })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Save eligible programs', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

test('institutional graduate policy has explicit levels, registration-only GPA and all-course grade rules', async ({ page }) => {
    const state = await fixture(page);
    await page.goto('/admin/workspace/registration/');
    await page.getByRole('button', { name: 'Undergraduate access to graduate courses', exact: true }).click();
    await page.getByLabel('Require graduate-course eligibility and approvals', { exact: true }).check();
    await page.getByLabel('Undergraduate academic level', { exact: true }).selectOption(id(21));
    await page.getByLabel('Graduate academic level', { exact: true }).selectOption(id(22));
    await expect(page.getByLabel('Minimum current undergraduate pursuit GPA', { exact: true })).toHaveValue('2.000');
    await page.getByLabel('Minimum grade points in every completed graduate course', { exact: true }).fill('3.000');
    await page.getByLabel('Reason for this decision', { exact: true }).fill('Fictional institutional approval.');
    await page.setViewportSize({ width: 320, height: 900 });
    await noOverflow(page);
    await page.screenshot({ path: '/tmp/etsis-graduate-policy-phone.png' });
    const scan = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => v.id)).toEqual([]);
    await page.getByRole('button', { name: 'Review policy', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Review graduate-course policy', exact: true })).toBeVisible();
    await expect(page.getByText('3.000', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Publish policy', exact: true }).click();
    await expect(page.getByText('Graduate-course registration policy published.', { exact: true })).toBeVisible();
    const posted = state.requests.find(r => r.path.endsWith('/graduate-registration-policy/publish/'));
    expect(posted.data.rules.minimum_graduate_grade_milli).toBe(3000);
    expect(posted.csrf).toBe('fictional-test-token');
    expect(state.errors).toEqual([]);
});

test('section policy reflows with keyboard access at 320px and 200% zoom', async ({ page }) => {
    await fixture(page);
    await page.setViewportSize({ width: 320, height: 900 });
    await sectionPolicy(page);
    await page.getByLabel('Require program cohort to include the section campus', { exact: true }).focus();
    await page.keyboard.press('Space');
    await expect(page.getByLabel('Require program cohort to include the section campus', { exact: true })).toBeChecked();
    await page.screenshot({ path: '/tmp/etsis-section-campus-phone.png' });
    await page.getByLabel('ARTS.UG — Fictional <Arts>', { exact: true }).focus();
    await page.keyboard.press('Space');
    await expect(page.getByLabel('ARTS.UG — Fictional <Arts>', { exact: true })).toBeChecked();
    await noOverflow(page);
    await page.screenshot({ path: '/tmp/etsis-section-program-phone.png' });
    const scan = await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => v.id)).toEqual([]);
    await page.setViewportSize({ width: 640, height: 900 });
    await page.evaluate(() => { document.body.style.zoom = '2'; });
    await noOverflow(page);
});

test('graduate approvals use a reviewed advisor decision and retain back navigation', async ({ page }) => {
    const state = await fixture(page);
    await page.goto('/admin/workspace/students/');
    await page.getByRole('searchbox', { name: 'Search this workspace', exact: true }).fill('Fictional');
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await page.getByRole('button', { name: 'Fictional Student', exact: true }).click();
    await page.getByRole('button', { name: 'Review graduate-course approvals', exact: true }).click();
    await page.getByRole('button', { name: 'SCI.501 · SCI.501.A · 26/FA — Fictional research', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Advisor approval', exact: true })).toBeVisible();
    await page.getByLabel('Reason for this decision', { exact: true }).fill('Fictional advisor review.');
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Approve as assigned advisor', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Confirm decision', exact: true }).click();
    await expect(page.getByText('Graduate-course decision recorded.', { exact: false })).toBeVisible();
    expect(state.requests.find(r => r.path.endsWith('/graduate-courses/00000000000000000000000001/confirm/')).data.action).toBe('advisor_approve');
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByLabel('Choose a graduate course section', { exact: true })).toBeVisible();
    expect(state.errors).toEqual([]);
});

test('policy history returns to the original unsaved draft and restores focus', async ({ page }) => {
    const state = await fixture(page);
    await page.goto('/admin/workspace/registration/');
    await page.getByRole('button', { name: 'Undergraduate access to graduate courses', exact: true }).click();
    await page.getByLabel('Minimum current undergraduate pursuit GPA', { exact: true }).fill('3.125');
    await page.getByLabel('Reason for this decision', { exact: true }).fill('Fictional unfinished policy reason.');
    await page.getByRole('button', { name: 'Check policy history', exact: true }).click();
    await page.getByRole('button', { name: 'Run history check', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'No graduate decision observed', exact: true, level: 3 })).toBeVisible();
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByLabel('Minimum current undergraduate pursuit GPA', { exact: true })).toHaveValue('3.125');
    await expect(page.getByLabel('Reason for this decision', { exact: true })).toHaveValue('Fictional unfinished policy reason.');
    await expect(page.getByRole('button', { name: 'Check policy history', exact: true })).toBeFocused();
    expect(state.requests.some(r => r.path.endsWith('/graduate-registration-policy/publish/'))).toBe(false);
    expect(state.errors).toEqual([]);
});

test('approval history returns to the same pursuit draft at phone size', async ({ page }) => {
    const state = await fixture(page);
    await page.goto('/admin/workspace/students/');
    await page.getByRole('searchbox', { name: 'Search this workspace', exact: true }).fill('Fictional');
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await page.getByRole('button', { name: 'Fictional Student', exact: true }).click();
    await page.getByRole('button', { name: 'Review graduate-course approvals', exact: true }).click();
    await page.getByRole('button', { name: 'SCI.501 · SCI.501.A · 26/FA — Fictional research', exact: true }).click();
    await page.getByLabel('Reason for this decision', { exact: true }).fill('Fictional unfinished approval reason.');
    await page.setViewportSize({ width: 320, height: 900 });
    await page.getByRole('button', { name: 'Check pursuit approval history', exact: true }).click();
    await page.getByRole('button', { name: 'Run history check', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Verified within this check', exact: true, level: 3 })).toBeVisible();
    await noOverflow(page);
    const scan = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => v.id)).toEqual([]);
    await page.screenshot({ path: '/tmp/etsis-graduate-history-phone.png' });
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByLabel('Reason for this decision', { exact: true })).toHaveValue('Fictional unfinished approval reason.');
    await expect(page.getByRole('button', { name: 'Check pursuit approval history', exact: true })).toBeFocused();
    expect(state.requests.some(r => r.path.endsWith('/graduate-courses/00000000000000000000000001/confirm/'))).toBe(false);
    expect(state.errors).toEqual([]);
});

test('lost policy authority prevents restoration of its draft after a history check', async ({ page }) => {
    const state = await fixture(page);
    await page.goto('/admin/workspace/registration/');
    await page.getByRole('button', { name: 'Undergraduate access to graduate courses', exact: true }).click();
    await page.getByLabel('Reason for this decision', { exact: true }).fill('Fictional private policy draft.');
    await page.getByRole('button', { name: 'Check policy history', exact: true }).click();
    state.policyDenied = true;
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByText('This information is no longer available to this account.', { exact: true })).toBeVisible();
    await expect(page.getByLabel('Reason for this decision', { exact: true })).toHaveCount(0);
    await expect(page.getByText('Fictional private policy draft.', { exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

async function openApprovals(page) {
    await page.goto('/admin/workspace/students/');
    await page.getByRole('searchbox', { name: 'Search this workspace', exact: true }).fill('Fictional');
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await page.getByRole('button', { name: 'Fictional Student', exact: true }).click();
    await page.getByRole('button', { name: 'Review graduate-course approvals', exact: true }).click();
    await page.getByRole('button', { name: 'SCI.501 · SCI.501.A · 26/FA — Fictional research', exact: true }).click();
}

test('support can inspect pursuit history when this section offers no approval action', async ({ page }) => {
    const state = await fixture(page);
    state.noApprovalActions = true;
    await openApprovals(page);
    await expect(page.getByRole('button', { name: 'Review decision', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Check pursuit approval history', exact: true }).click();
    await page.getByRole('button', { name: 'Run history check', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Verified within this check', exact: true, level: 3 })).toBeVisible();
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Check pursuit approval history', exact: true })).toBeFocused();
    expect(state.errors).toEqual([]);
});

test('lost approval access clears the private draft on return from support', async ({ page }) => {
    const state = await fixture(page);
    await openApprovals(page);
    await page.getByLabel('Reason for this decision', { exact: true }).fill('Fictional private approval draft.');
    await page.getByRole('button', { name: 'Check pursuit approval history', exact: true }).click();
    state.approvalDenied = true;
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByText('This information is no longer available to this account.', { exact: true })).toBeVisible();
    await expect(page.getByLabel('Reason for this decision', { exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});


test('campus rule saves independently of program selection and reopens with one action icon', async ({ page }) => {
    const state = await fixture(page);
    await sectionPolicy(page);
    const rule = page.getByLabel('Require program cohort to include the section campus', { exact: true });
    await expect(rule).not.toBeChecked();
    await rule.check();
    const save = page.getByRole('button', { name: 'Save eligible programs', exact: true });
    await expect(save.locator('.bi')).toHaveCount(1);
    await save.click();
    await expect.poll(() => state.campus).toBe(true);
    expect(state.saved).toEqual([]);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await page.getByRole('button', { name: 'Eligible programs', exact: true }).click();
    await expect(rule).toBeChecked();
    await rule.uncheck();
    await save.click();
    await expect.poll(() => state.campus).toBe(false);
    expect(state.saved).toEqual([]);
    expect(state.errors).toEqual([]);
});
