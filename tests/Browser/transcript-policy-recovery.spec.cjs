const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, fill, review, id } = require('./support/transcript-calculation-fixture.cjs');
const button = (page, name) => page.getByRole('button', { name, exact: true });
const click = (page, name) => button(page, name).click();
const body = page => page.locator('#drawer-body');
const narrative = '  Fictional private publication evidence.  ';
async function draft(page) { await fill(page); await page.getByLabel('Reason for this publication', { exact: true }).fill(narrative); }
async function denied(page) {
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page).locator('input, select, textarea')).toHaveCount(0); await expect(body(page)).not.toContainText(narrative.trim());
}
const sample = n => ({ id: id(n), code: `F${n}`, label: 'Fictional profile', active: true, levels: [], repeat_credit: 'highest_earned',
    repeat_gpa: 'highest_grade', transfer_gpa: 'exclude', attempt_order: 'academic_period' });

test('initial policy setup and new-profile identity retry independently without provider details or phantom profiles', async ({ page }) => {
    const f = await fixture(page, { failures: { editor: 503 } }); await expect(body(page)).toContainText('Calculation-policy setup could not be read.');
    await expect(body(page)).not.toContainText('Fictional private policy source trace'); f.state.failures = {}; await click(page, 'Retry calculation-policy read');
    f.state.failures['profile-id'] = 503; await click(page, 'Add calculation profile');
    await expect(button(page, 'Retry adding calculation profile')).toBeVisible(); expect(f.calls.filter(call => call.path.endsWith('/profile-id/'))).toHaveLength(1);
    f.state.failures = {}; await click(page, 'Retry adding calculation profile'); await expect(page.getByLabel('Profile code', { exact: true })).toHaveCount(1);
    expect(f.calls.filter(call => call.path.endsWith('/profile-id/'))).toHaveLength(2); expect(f.errors).toEqual([]);
});

test('failed level pages retry the exact query and cursor and retain choices and raw drafts through revision', async ({ page }) => {
    const f = await fixture(page); await draft(page); await page.getByLabel('Profile name', { exact: true }).fill('  Fictional raw name  ');
    await page.getByLabel('Search academic levels', { exact: true }).fill('  Fictional UG  '); await click(page, 'Find levels');
    await page.getByLabel('UG · Undergraduate', { exact: true }).check(); f.state.failures.levels = 503; await click(page, 'Load more levels');
    await expect(button(page, 'Retry academic-level lookup')).toBeVisible(); f.state.failures = {}; await click(page, 'Retry academic-level lookup');
    const reads = f.calls.filter(call => call.path.endsWith('/levels/')); expect(reads).toHaveLength(3); expect(reads[1].query).toBe(reads[2].query);
    expect(new URLSearchParams(reads[2].query).get('search')).toBe('Fictional UG'); expect(new URLSearchParams(reads[2].query).get('after')).toBe(id(31));
    await page.getByLabel('GR · Graduate <script>fictional</script>', { exact: true }).check(); await review(page);
    await click(page, 'Reload published version and keep draft');
    await expect(page.getByLabel('Profile name', { exact: true })).toHaveValue('  Fictional raw name  ');
    await expect(page.getByLabel('Reason for this publication', { exact: true })).toHaveValue(narrative);
    await expect(page.getByLabel('Search academic levels', { exact: true })).toHaveValue('  Fictional UG  ');
    await expect(page.getByLabel('UG · Undergraduate', { exact: true })).toBeChecked(); await expect(page.getByLabel('GR · Graduate <script>fictional</script>', { exact: true })).toBeChecked();
    expect(f.calls.filter(call => call.path.endsWith('/levels/'))).toHaveLength(3); expect(f.errors).toEqual([]);
});

test('profile queries are independent and removing a profile retires its delayed level page', async ({ page }) => {
    const f = await fixture(page); await draft(page); await page.getByLabel('Search academic levels', { exact: true }).fill('first');
    let release; f.state.gates.levels = new Promise(resolve => { release = resolve; }); await click(page, 'Find levels');
    await expect.poll(() => f.calls.filter(call => call.path.endsWith('/levels/')).length).toBe(1); f.state.gates = {};
    await click(page, 'Add calculation profile'); const cards = body(page).getByRole('region', { name: 'Calculation profile', exact: true });
    await cards.nth(1).getByLabel('Search academic levels', { exact: true }).fill('second'); await cards.nth(1).getByRole('button', { name: 'Find levels', exact: true }).click();
    await expect(cards.nth(1).getByLabel('UG · Undergraduate', { exact: true })).toBeVisible();
    await cards.first().getByRole('button', { name: 'Remove this profile', exact: true }).click();
    const response = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/levels/') && new URL(r.url()).searchParams.get('search') === 'first');
    release(); await response; await page.waitForLoadState('networkidle');
    await expect(cards).toHaveCount(1); await expect(cards.getByLabel('Search academic levels', { exact: true })).toHaveValue('second'); expect(f.errors).toEqual([]);
});

test('an interrupted policy review repeats the same proposal and requires a fresh complete-policy acknowledgement', async ({ page }) => {
    const f = await fixture(page); await draft(page); f.state.failures.review = 503; await click(page, 'Review calculation publication');
    f.state.failures = {}; await click(page, 'Retry calculation publication review');
    await expect(button(page, 'Publish calculation policy')).toBeDisabled();
    const reads = f.calls.filter(call => call.path.endsWith('/review/')); expect(reads).toHaveLength(2); expect(reads[0].data).toEqual(reads[1].data);
    const consent = page.getByLabel('I reviewed the complete proposed policy and its changes.', { exact: true }); await consent.check(); await expect(button(page, 'Publish calculation policy')).toBeEnabled();
    await consent.uncheck(); await expect(button(page, 'Publish calculation policy')).toBeDisabled(); await click(page, 'Reload published version and keep draft');
    await expect(page.getByLabel('Reason for this publication', { exact: true })).toHaveValue(narrative); await click(page, 'Review calculation publication');
    await expect(consent).not.toBeChecked(); await expect(button(page, 'Publish calculation policy')).toBeDisabled(); expect(f.errors).toEqual([]);
});

test('raw empty profile fields and an unavailable profile survive reload until explicit replacement', async ({ page }) => {
    const f = await fixture(page); await draft(page);
    for (const label of ['Profile code', 'Profile name', 'Reason for this publication']) await page.getByLabel(label, { exact: true }).fill('');
    await page.getByLabel('Available for new transcript reviews', { exact: true }).uncheck(); await click(page, 'Reload published version and keep draft');
    for (const label of ['Profile code', 'Profile name', 'Reason for this publication']) await expect(page.getByLabel(label, { exact: true })).toHaveValue('');
    await expect(page.getByLabel('Available for new transcript reviews', { exact: true })).not.toBeChecked(); await click(page, 'Review calculation publication');
    expect(f.calls.filter(call => call.path.endsWith('/review/'))).toHaveLength(0); await click(page, 'Replace draft with current publication');
    await expect(page.getByLabel('Profile code', { exact: true })).toHaveCount(0); await expect(page.getByLabel('Reason for this publication', { exact: true })).toHaveValue(''); expect(f.errors).toEqual([]);
});

test('original publication recovery locks consent and navigation, preserves a later policy, and separates a failed optional current read', async ({ page }) => {
    const f = await fixture(page, { interruptOnce: true }); await draft(page); await review(page); await click(page, 'Publish calculation policy');
    const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(page.getByLabel('I reviewed the complete proposed policy and its changes.', { exact: true })).toBeDisabled();
    await expect(button(page, 'Reload published version and keep draft')).toBeDisabled();
    await page.keyboard.press('Escape'); await click(page, 'Close record'); await expect(retry).toBeVisible();
    await page.locator('.workspace-nav-link[data-workspace="students"]').evaluate(control => control.click());
    await expect(page.locator('.workspace-nav-link[data-workspace="transcripts"]')).toHaveAttribute('aria-current', 'page');
    f.later(); f.state.failures.editor = 503; await retry.click(); await expect(button(page, 'Retry calculation-policy read')).toBeEnabled();
    expect(f.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(2);
    await click(page, 'Show original calculation publication receipt'); await expect(body(page)).toContainText('Publication 1 confirms the original proposal.');
    f.state.failures = {}; await click(page, 'Read current calculation policy'); await expect(body(page)).toContainText('Published policy version: 2');
    await expect(page.getByLabel('GPA for repeated courses', { exact: true })).toHaveValue('all_eligible'); await expect(page.getByLabel('Reason for this publication', { exact: true })).toHaveValue('');
    const commands = f.calls.filter(call => call.path.endsWith('/confirm/')).map(call => call.data); expect(commands[0]).toEqual(commands[1]); expect(f.accepted.size).toBe(1); expect(f.errors).toEqual([]);
});

for (const stage of ['editor', 'profile-id', 'levels', 'review', 'confirm', 'current']) test(`policy ${stage} denial clears every draft and original receipt`, async ({ page }) => {
    const f = await fixture(page, stage === 'editor' ? { failures: { editor: 403 } } : {});
    if (stage !== 'editor') {
        if (stage !== 'profile-id') await draft(page);
        if (['confirm', 'current'].includes(stage)) await review(page);
        f.state.failures[stage === 'current' ? 'editor' : stage] = 403;
        await click(page, stage === 'profile-id' ? 'Add calculation profile' : stage === 'levels' ? 'Find levels' : stage === 'review' ? 'Review calculation publication' : 'Publish calculation policy');
    }
    await denied(page); expect(f.errors).toEqual([]);
});

const damage = [
    ['editor', 'publication identity', value => { value.version = 1; value.publication_id = null; }],
    ['editor', 'duplicate profiles', value => { value.version = 1; value.publication_id = id(80); value.definition = [sample(1), sample(1)]; }],
    ['editor', 'oversized definition', value => { value.version = 1; value.publication_id = id(80); value.definition = Array.from({ length: 21 }, (_, n) => sample(n + 1)); }],
    ['editor', 'unknown grading choice', value => { value.version = 1; value.publication_id = id(80); value.definition = [{ ...sample(1), repeat_gpa: 'invented' }]; }],
    ['editor', 'missing retained-level label', value => { value.version = 1; value.publication_id = id(80); value.definition = [{ ...sample(1), levels: [id(90)] }]; }],
    ['profile-id', 'invalid identity', value => { value.id = 'invalid'; }],
    ['levels', 'duplicate choices', value => { value.items.push(structuredClone(value.items[0])); }],
    ['levels', 'unbound cursor', value => { value.next_after = id(99); }],
    ['levels', 'oversized page', value => { value.items = Array.from({ length: 21 }, (_, n) => ({ ...value.items[0], id: id(n + 1) })); }],
    ['review', 'before publication', value => { value.before = [sample(5)]; }],
    ['review', 'proposed rule', value => { value.definition[0].repeat_gpa = 'all_eligible'; }],
    ['review', 'profile availability', value => { value.definition[0].active = false; }],
    ['review', 'selected scope', value => { value.definition[0].levels = [id(31)]; }],
    ['review', 'reason', value => { value.reason = 'Other proposal'; }],
    ['review', 'version', value => { value.version++; }],
    ['review', 'empty proof', value => { value.review_token = ''; }],
    ['confirm', 'original identity', value => { value.publication_id = id(90); }],
    ['confirm', 'original version', value => { value.version++; }],
];
for (const [stage, label, change] of damage) test(`malformed policy ${stage} ${label} cannot advance a private publication`, async ({ page }) => {
    const f = await fixture(page, stage === 'editor' ? { damage: { editor: change } } : {});
    if (stage !== 'editor') {
        if (stage !== 'profile-id') await draft(page);
        if (stage === 'confirm') await review(page);
        f.state.damage[stage] = change;
        await click(page, stage === 'profile-id' ? 'Add calculation profile' : stage === 'levels' ? 'Find levels' : stage === 'review' ? 'Review calculation publication' : 'Publish calculation policy');
    }
    await denied(page);
    if (stage === 'confirm') expect(f.calls.filter(call => call.path.endsWith('/editor/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test('a retired review and reattached obsolete controls cannot restore or publish a superseded proposal', async ({ page }) => {
    const f = await fixture(page, { deferReview: true }); await draft(page);
    const old = await page.getByRole('button', { name: 'Review calculation publication', exact: true }).elementHandle(); await click(page, 'Review calculation publication');
    await click(page, 'Reload published version and keep draft'); await expect(page.getByLabel('Reason for this publication', { exact: true })).toHaveValue(narrative);
    const response = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/review/')); f.release(); await response; await page.waitForLoadState('networkidle');
    await expect(button(page, 'Publish calculation policy')).toHaveCount(0);
    await old.evaluate(element => { element.disabled = false; document.querySelector('.record-task-content').append(element); element.click(); element.remove(); });
    expect(f.calls.filter(call => call.path.endsWith('/review/'))).toHaveLength(1); expect(f.errors).toEqual([]);
});

test('fifty sparse academic-level pages stop with a visible bounded-work alert', async ({ page }) => {
    let pages = 0;
    const f = await fixture(page, { damage: { levels: value => { const row = { id: id(100 + pages++), code: 'FICT', title: 'Fictional level', active: true }; value.items = [row]; value.next_after = row.id; } } });
    await draft(page); await click(page, 'Find levels');
    for (let n = 0; n < 49; n++) await click(page, 'Load more levels');
    await click(page, 'Load more levels'); await expect(body(page).getByRole('alert')).toContainText('The academic-level page limit was reached.');
    expect(pages).toBe(50); expect(f.errors).toEqual([]);
});

test('enlarged uncertain publication recovery retains visible keyboard focus and narrow reflow', async ({ page }) => {
    const f = await fixture(page, { interruptOnce: true }); await draft(page); await review(page); await click(page, 'Publish calculation policy');
    const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled(); await page.setViewportSize({ width: 320, height: 1000 });
    const size = await retry.evaluate(element => parseFloat(getComputedStyle(element).fontSize)); await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await expect.poll(() => retry.evaluate(element => parseFloat(getComputedStyle(element).fontSize))).toBeGreaterThanOrEqual(size * 2);
    await retry.focus(); await retry.scrollIntoViewIfNeeded(); await expect(retry).toBeFocused();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(await body(page).locator('.record-task-content').evaluate(element => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
    await page.screenshot({ path: '/tmp/etsis-transcript-policy-retry-phone.png' }); await retry.press('Enter');
    await expect(body(page)).toContainText('Published policy version: 1'); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
});

test('a same-version current publication mismatch clears private setup after a verified original receipt', async ({ page }) => {
    const f = await fixture(page); await draft(page); await review(page);
    f.state.damage.editor = value => { value.publication_id = id(98); };
    await click(page, 'Publish calculation policy'); await denied(page); expect(f.accepted.size).toBe(1); expect(f.errors).toEqual([]);
});

test('academic-level loading stops at two hundred choices and selection refuses a twenty-first reference', async ({ page }) => {
    let pages = 0;
    const f = await fixture(page, { damage: { levels: value => {
        const start = pages++ * 20; value.items = Array.from({ length: 20 }, (_, n) => ({ id: id(start + n + 100), code: `L${start + n}`, title: 'Fictional level', active: true }));
        value.next_after = value.items.at(-1).id;
    } } });
    await draft(page); await click(page, 'Find levels');
    for (let n = 0; n < 20; n++) await page.getByLabel(`L${n} · Fictional level`, { exact: true }).check();
    await click(page, 'Load more levels'); const extra = page.getByLabel('L20 · Fictional level', { exact: true });
    await extra.click(); await expect(extra).not.toBeChecked(); await expect(body(page).getByRole('alert')).toContainText('Select at most twenty');
    for (let n = 0; n < 8; n++) await click(page, 'Load more levels');
    await expect(button(page, 'Load more levels')).toBeHidden(); await expect(body(page)).toContainText('Narrow the search to load more academic levels.'); expect(pages).toBe(10);
    await review(page); expect(f.calls.filter(call => call.path.endsWith('/review/')).at(-1).data.definition[0].levels).toHaveLength(20); expect(f.errors).toEqual([]);
});

test('a reattached earlier acknowledgement and publish button cannot approve another policy review', async ({ page }) => {
    const f = await fixture(page); await draft(page); await review(page);
    const consent = await page.getByLabel('I reviewed the complete proposed policy and its changes.', { exact: true }).elementHandle();
    const publish = await button(page, 'Publish calculation policy').elementHandle(); await click(page, 'Reload published version and keep draft');
    await consent.evaluate(element => { document.querySelector('.record-task-content').append(element); element.checked = true; element.disabled = false; element.dispatchEvent(new Event('change')); element.remove(); });
    await publish.evaluate(element => { document.querySelector('.record-task-content').append(element); element.disabled = false; element.click(); element.remove(); });
    expect(f.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(0); await expect(page.getByLabel('Reason for this publication', { exact: true })).toHaveValue(narrative); expect(f.errors).toEqual([]);
});

test('a whitespace-only publication reason has a field-associated error and sends no proposal', async ({ page }) => {
    const f = await fixture(page); await draft(page); const reason = page.getByLabel('Reason for this publication', { exact: true });
    await reason.fill('   '); await click(page, 'Review calculation publication');
    expect(await reason.evaluate(element => element.validationMessage)).toBe('Enter a reason for this calculation publication.');
    expect(f.calls.filter(call => call.path.endsWith('/review/'))).toHaveLength(0); await reason.fill(narrative); await review(page); expect(f.errors).toEqual([]);
});
