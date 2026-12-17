const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, fill, review, id } = require('./support/transcript-calculation-fixture.cjs');

async function accessible(page) {
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}

test('publish explicit profiles with paged level choices, escaped text and narrow keyboard access', async ({ page }) => {
    const f = await fixture(page);
    await fill(page);
    await page.getByRole('button', { name: 'Find levels', exact: true }).click();
    await page.getByLabel('UG · Undergraduate', { exact: true }).check();
    await page.getByRole('button', { name: 'Load more levels', exact: true }).click();
    await page.getByLabel('GR · Graduate <script>fictional</script>', { exact: true }).check();
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await accessible(page);
    await review(page);
    await expect(page.locator('#drawer-body script')).toHaveCount(0);
    await accessible(page);
    await expect(page.locator('#drawer-body')).toContainText('New transcript reviews and printable unofficial copies');
    await page.screenshot({ path: '/tmp/etsis-transcript-policy-review-phone.png' });
    await page.getByRole('button', { name: 'Publish calculation policy', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByLabel('Profile code', { exact: true })).toHaveValue('FICT');
    await expect(page.getByLabel('Profile code', { exact: true })).toHaveAttribute('readonly', '');
    await expect(page.locator('#drawer-body')).toContainText('Published policy version: 1');
    const post = f.calls.find(x => x.path.endsWith('/confirm/'));
    expect(post.data.definition[0]).toMatchObject({ repeat_credit: 'highest_earned', repeat_gpa: 'highest_grade', transfer_gpa: 'exclude', levels: [id(31), id(32)] });
    expect(post.csrf).toBe('fictional-test-token');
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('a stale publication reloads its version while preserving and freshly reviewing the full draft', async ({ page }) => {
    const f = await fixture(page, { rejectOnce: true }); await fill(page); await review(page);
    await page.getByRole('button', { name: 'Publish calculation policy', exact: true }).click();
    await expect(page.locator('#drawer-body [role="alert"]').filter({ hasText: 'This review is no longer current' })).toBeFocused();
    await page.getByRole('button', { name: 'Reload published version and keep draft', exact: true }).click();
    await expect(page.getByLabel('Profile code', { exact: true })).toHaveValue('FICT');
    await expect(page.getByLabel('Reason for this publication', { exact: true })).toHaveValue('Fictional reviewed institutional approval.');
    await review(page);
    await expect(page.getByRole('heading', { name: 'OTHER · Fictional intervening publication', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Publish calculation policy', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Published policy version: 2');
    expect(f.calls.filter(x => x.path.endsWith('/review/')).map(x => x.data.version)).toEqual([0, 1]);
    expect(f.errors).toEqual([]);
});

test('an empty level page for a different search retires the private draft', async ({ page }) => {
    await fixture(page);
    await fill(page);
    await page.route('**/transcript-calculations/levels/**', route =>
        route.fulfill({ json: { search: 'different search', after: null, items: [], next_after: null } }));
    await page.getByRole('button', { name: 'Find levels', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    await expect(page.getByLabel('Reason for this publication', { exact: true })).toHaveCount(0);
});

test('an interrupted policy publication freezes its original proof and preserves a later publication', async ({ page }) => {
    const f = await fixture(page, { interruptOnce: true }); await fill(page); await review(page);
    await page.getByRole('button', { name: 'Publish calculation policy', exact: true }).click();
    await expect(page.getByLabel('Reason for this publication', { exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Reload published version and keep draft', exact: true })).toBeDisabled();
    f.later();
    await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Published policy version: 2');
    await expect(page.getByLabel('GPA for repeated courses', { exact: true })).toHaveValue('all_eligible');
    const calls = f.calls.filter(x => x.path.endsWith('/confirm/'));
    expect(calls).toHaveLength(2); expect(calls[0].data).toEqual(calls[1].data);
    expect(f.accepted.size).toBe(1); expect(f.errors).toEqual([]);
});

test('denied publication clears all private draft fields and proposal values', async ({ page }) => {
    const f = await fixture(page, { denyConfirm: true }); await fill(page); await review(page);
    await page.getByRole('button', { name: 'Publish calculation policy', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    await expect(page.locator('#drawer-body input, #drawer-body textarea, #drawer-body select')).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText('FICT');
    expect(f.accepted.size).toBe(0); expect(f.errors).toEqual([]);
});

test('a delayed calculation review cannot reopen a closed drawer', async ({ page }) => {
    const f = await fixture(page, { deferReview: true }); await fill(page);
    await page.getByRole('button', { name: 'Review calculation publication', exact: true }).click();
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    const response = page.waitForResponse(r => r.url().endsWith('/sis/transcript-calculations/review/'));
    f.release(); await response; await page.waitForLoadState('networkidle');
    await expect(page.locator('#drawer-body')).toBeEmpty(); expect(f.errors).toEqual([]);
});
