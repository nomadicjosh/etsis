const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, open } = require('./support/course-auditing-fixture.cjs');
const body = page => page.locator('#drawer-body');
const button = (page, name) => page.getByRole('button', { name, exact: true });
const click = (page, name) => button(page, name).click();
async function draft(page, fee = '12.30', self = false) {
    await page.getByLabel('Allow auditing for this section', { exact: true }).check();
    await page.getByLabel('Allow students to request an audit seat', { exact: true }).setChecked(self);
    await page.getByLabel('Audit section fee (USD)', { exact: true }).fill(fee);
}
async function retained(page, fee = '12.30', self = false) {
    await expect(page.getByLabel('Allow auditing for this section', { exact: true })).toBeChecked();
    await expect(page.getByLabel('Allow students to request an audit seat', { exact: true })).toBeChecked({ checked: self });
    await expect(page.getByLabel('Audit section fee (USD)', { exact: true })).toHaveValue(fee);
}
async function denied(page) {
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page).locator('input, select, textarea')).toHaveCount(0); await expect(button(page, 'Review offering publication')).toHaveCount(0);
}

test('opening audit rules retries only its private source without exposing upstream details', async ({ page }) => {
    const f = await fixture(page, { faults: { current: 503 } }); await open(page);
    await expect(body(page)).toContainText('Audit rules could not be read.'); await expect(body(page)).not.toContainText('Fictional private audit-rule source trace');
    f.faults = {}; await click(page, 'Retry audit-rule read'); await expect(page.getByLabel('Allow auditing for this section', { exact: true })).not.toBeChecked();
    expect(f.calls.filter(call => call.path.endsWith('/auditing/current/')).map(call => call.data)).toEqual([{}, {}]); expect(f.errors).toEqual([]);
});

test('a stale save needs explicit current-version adoption and retains the complete raw proposal through a failed comparison', async ({ page }) => {
    const f = await fixture(page); await open(page); await draft(page);
    f.change({ fee_minor: 5000, self_service: true }); const latest = f.revision;
    await click(page, 'Save audit rules'); await expect(button(page, 'Save audit rules')).toBeDisabled();
    await retained(page); await expect(button(page, 'Review offering publication')).toBeDisabled();
    f.faults.current = 503; await click(page, 'Read and compare current audit rules');
    await expect(body(page)).toContainText('Audit rules could not be read.'); f.faults = {}; await click(page, 'Retry audit-rule read');
    await expect(page.getByRole('region', { name: 'Current saved audit rules', exact: true })).toContainText('50.00 USD');
    await expect(page.getByRole('region', { name: 'Your proposed audit rules', exact: true })).toContainText('12.30 USD');
    expect(f.calls.filter(call => call.path.endsWith('/auditing/save/'))).toHaveLength(1);
    await click(page, 'Use current version and keep my draft'); await retained(page); await click(page, 'Save audit rules');
    await expect(body(page)).toContainText('Audit rules saved.');
    const saves = f.calls.filter(call => call.path.endsWith('/auditing/save/')); expect(saves).toHaveLength(2);
    expect(saves[1].data).toEqual({ allowed: true, self_service: false, fee_minor: 1230, revision: latest }); expect(saves[1].data.revision).not.toBe(saves[0].data.revision);
    expect(f.policy).toEqual({ fee_minor: 1230, self_service: false }); expect(f.errors).toEqual([]);
});

test('a lost accepted save cannot overwrite later rules or claim an original receipt from a current read', async ({ page }) => {
    const f = await fixture(page); await open(page); await draft(page, '0.00', true); f.lost = true; await click(page, 'Save audit rules');
    await expect(body(page)).toContainText('The save result is unknown.'); await expect(button(page, 'Save audit rules')).toBeDisabled();
    f.change({ fee_minor: 7500, self_service: false }); await click(page, 'Read and compare current audit rules');
    await expect(body(page)).toContainText('The earlier save result remains unknown.');
    await expect(page.getByRole('region', { name: 'Current saved audit rules', exact: true })).toContainText('75.00 USD');
    await expect(page.getByRole('region', { name: 'Your proposed audit rules', exact: true })).toContainText('0.00 USD');
    await click(page, 'Replace my draft with current rules'); await retained(page, '75.00', false);
    await expect(body(page)).not.toContainText('Audit rules saved.'); await expect(body(page)).toContainText('Current audit rules verified.');
    await expect(button(page, 'Review offering publication')).toBeEnabled(); expect(f.calls.filter(call => call.path.endsWith('/auditing/save/'))).toHaveLength(1); expect(f.errors).toEqual([]);
});

test('observing current rules equal to an uncertain proposal enables separate publication without another save', async ({ page }) => {
    const f = await fixture(page); await open(page); await draft(page, '0.00', false); f.lost = true; await click(page, 'Save audit rules');
    await expect(body(page)).toContainText('The save result is unknown.'); await click(page, 'Read and compare current audit rules');
    await click(page, 'Use current version and keep my draft'); await retained(page, '0.00', false);
    await expect(body(page)).toContainText('Current audit rules verified.'); await expect(body(page)).not.toContainText('Audit rules saved.');
    await expect(button(page, 'Save audit rules')).toBeDisabled(); await expect(button(page, 'Review offering publication')).toBeEnabled();
    expect(f.calls.filter(call => call.path.endsWith('/auditing/save/'))).toHaveLength(1); expect(f.errors).toEqual([]);
});

test('a changed currency requires explicit replacement and does not reinterpret the retained fee', async ({ page }) => {
    const f = await fixture(page); await open(page); await draft(page); f.change({ fee_minor: 2000, self_service: true }, 'JPY');
    await click(page, 'Read and compare current audit rules'); await expect(button(page, 'Use current version and keep my draft')).toBeDisabled();
    await expect(body(page)).toContainText('No currency conversion is inferred.');
    await expect(page.getByRole('region', { name: 'Your proposed audit rules', exact: true })).toContainText('12.30 USD');
    await click(page, 'Return to my audit draft'); await retained(page); await expect(button(page, 'Save audit rules')).toBeDisabled();
    await click(page, 'Read and compare current audit rules'); await click(page, 'Replace my draft with current rules');
    await expect(page.getByLabel('Audit section fee (JPY)', { exact: true })).toHaveValue('2000');
    await expect(button(page, 'Review offering publication')).toBeEnabled(); expect(f.calls.filter(call => call.path.endsWith('/auditing/save/'))).toHaveLength(0); expect(f.errors).toEqual([]);
});

test('empty fees and unchecked choices survive comparison returns while disabled auditing remains distinct from a zero fee', async ({ page }) => {
    const f = await fixture(page); f.change({ fee_minor: 2500, self_service: true }); await open(page); await draft(page, '', false);
    await page.getByLabel('Allow auditing for this section', { exact: true }).uncheck(); await click(page, 'Read and compare current audit rules');
    await expect(page.getByRole('region', { name: 'Your proposed audit rules', exact: true })).toContainText('Auditing is not allowed');
    await click(page, 'Return to my audit draft'); await expect(page.getByLabel('Audit section fee (USD)', { exact: true })).toHaveValue('');
    await expect(page.getByLabel('Allow students to request an audit seat', { exact: true })).not.toBeChecked();
    await page.getByLabel('Allow auditing for this section', { exact: true }).check(); await click(page, 'Save audit rules');
    expect(f.calls.filter(call => call.path.endsWith('/auditing/save/'))).toHaveLength(0);
    await page.getByLabel('Allow auditing for this section', { exact: true }).uncheck(); await click(page, 'Save audit rules');
    await expect(body(page)).toContainText('Audit rules saved.'); expect(f.policy).toBeNull(); expect(f.errors).toEqual([]);
});

for (const stage of ['opening', 'comparison', 'save']) test(`audit-rule ${stage} denial clears the draft and publication action`, async ({ page }) => {
    const f = await fixture(page, stage === 'opening' ? { faults: { current: 403 } } : {}); await open(page);
    if (stage !== 'opening') { await draft(page); f.faults[stage === 'comparison' ? 'current' : 'save'] = 403;
        await click(page, stage === 'comparison' ? 'Read and compare current audit rules' : 'Save audit rules'); }
    await denied(page); expect(f.errors).toEqual([]);
});

const damaged = [
    ['current', 'missing policy', value => { delete value.policy; }],
    ['current', 'bad currency', value => { value.currency = 'BAD!'; }],
    ['current', 'revision', value => { value.revision = 'invalid'; }],
    ['current', 'malformed policy', value => { value.policy = { fee_minor: -1, self_service: false }; }],
    ['current', 'incomplete policy', value => { value.policy = { fee_minor: 0 }; }],
    ['save', 'different fee', value => { value.policy.fee_minor++; }],
    ['save', 'different availability', value => { value.policy.self_service = true; }],
    ['save', 'missing policy', value => { value.policy = null; }],
    ['save', 'changed currency', value => { value.currency = 'JPY'; }],
    ['save', 'bad revision', value => { value.revision = 'invalid'; }],
];
for (const [stage, label, damage] of damaged) test(`malformed audit ${stage} ${label} cannot unlock publication`, async ({ page }) => {
    const f = await fixture(page, stage === 'current' ? { damage: { current: damage } } : {}); await open(page);
    if (stage === 'save') { await draft(page); f.damage.save = damage; await click(page, 'Save audit rules'); }
    await denied(page); expect(f.errors).toEqual([]);
});

test('an in-flight draft save blocks native close and navigation and cannot refill a forcibly replaced task', async ({ page }) => {
    const f = await fixture(page); await open(page); await draft(page); let release; f.gates.save = new Promise(resolve => { release = resolve; });
    await click(page, 'Save audit rules'); await expect(page.getByLabel('Audit section fee (USD)', { exact: true })).toBeDisabled();
    await page.keyboard.press('Escape'); await click(page, 'Close record'); await expect(page.locator('#record-drawer')).toBeVisible();
    await page.locator('.workspace-nav-link[data-workspace="students"]').evaluate(element => element.click());
    await expect(page.locator('.workspace-nav-link[data-workspace="courses"]')).toHaveAttribute('aria-current', 'page');
    await body(page).locator('.record-task-content').evaluate(element => element.replaceWith(document.createTextNode('Replacement task')));
    const response = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/auditing/save/')); release(); await response; await page.waitForLoadState('networkidle');
    await expect(body(page)).toContainText('Replacement task'); await expect(body(page)).not.toContainText('Audit rules saved.');
    expect(f.calls.filter(call => call.path.endsWith('/auditing/save/'))).toHaveLength(1); expect(f.errors).toEqual([]);
});

for (const status of [200, 403]) test(`a retired audit comparison ${status} cannot replace a revised proposal`, async ({ page }) => {
    const f = await fixture(page); await open(page); await draft(page); let release;
    if (status === 200) f.gates.current = new Promise(resolve => { release = resolve; });
    else {
        await page.route('**/auditing/current/', async route => { await new Promise(resolve => { release = resolve; }); await route.fulfill({ status, json: {} }); });
    }
    const count = f.calls.filter(call => call.path.endsWith('/auditing/current/')).length;
    await click(page, 'Read and compare current audit rules'); await expect(button(page, 'Return to my audit draft')).toBeVisible();
    if (status === 200) await expect.poll(() => f.calls.filter(call => call.path.endsWith('/auditing/current/')).length).toBe(count + 1);
    await click(page, 'Return to my audit draft'); await page.getByLabel('Audit section fee (USD)', { exact: true }).fill('9.87');
    const response = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/auditing/current/')); release(); await response; await page.waitForLoadState('networkidle');
    await retained(page, '9.87'); expect(f.errors).toEqual([]);
});

test('an obsolete reattached audit form cannot save its earlier proposal', async ({ page }) => {
    const f = await fixture(page); await open(page); await draft(page); const form = await body(page).getByRole('form', { name: 'Course auditing', exact: true }).elementHandle();
    await click(page, 'Read and compare current audit rules'); await click(page, 'Return to my audit draft');
    await form.evaluate(element => { document.querySelector('.record-task-content').append(element); element.dispatchEvent(new Event('submit', { cancelable: true })); element.remove(); });
    expect(f.calls.filter(call => call.path.endsWith('/auditing/save/'))).toHaveLength(0); expect(f.errors).toEqual([]);
});

test('enlarged uncertain audit-save recovery has keyboard comparison, visible focus and narrow reflow', async ({ page }) => {
    const f = await fixture(page); await open(page); await draft(page, '0.00', false); f.lost = true; await click(page, 'Save audit rules');
    await expect(body(page)).toContainText('The save result is unknown.'); const compare = button(page, 'Read and compare current audit rules');
    await page.setViewportSize({ width: 320, height: 1000 }); const size = await compare.evaluate(element => parseFloat(getComputedStyle(element).fontSize));
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await expect.poll(() => compare.evaluate(element => parseFloat(getComputedStyle(element).fontSize))).toBeGreaterThanOrEqual(size * 2);
    await compare.focus(); await compare.scrollIntoViewIfNeeded(); await expect(compare).toBeFocused();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(await body(page).locator('.record-task-content').evaluate(element => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
    await page.screenshot({ path: '/tmp/etsis-audit-policy-recovery-phone.png' }); await compare.press('Enter');
    await expect(page.getByRole('region', { name: 'Your proposed audit rules', exact: true })).toContainText('0.00 USD');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
});
