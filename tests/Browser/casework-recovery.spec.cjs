const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/casework-recovery-fixture.cjs');
const region = page => page.getByRole('region', { name: 'Application checklist and follow-up', exact: true });
const button = (page, name) => region(page).getByRole('button', { name, exact: true });
const calls = (page, stage) => page.evaluate(stage => window.caseState.calls.filter(call => call.stage === stage), stage);
const actions = [['casework', 'Save casework', 'current'], ['preset', 'Save preset', 'preset']];

test('a checklist preset page for another program clears private casework before displaying any preset', async ({ page }) => {
    await fixture(page, 'casework');
    await page.evaluate(() => { window.caseState.foreignPresetPage = true; });
    await region(page).getByText('Reusable checklists', { exact: true }).click();
    await button(page, 'Find presets').click();
    await expect(region(page).getByRole('alert')).toContainText('Private casework details have been cleared');
    await expect(region(page)).not.toContainText('Fictional preset');
    expect(await calls(page, 'write')).toHaveLength(0);
});
for (const [kind, save, current] of actions) for (const failure of ['lost reply', 409, 503]) test(`${kind} preserves exact saved instructions through ${failure}`, async ({ page }) => {
    const f = await fixture(page, kind); await page.evaluate(({ failure, current }) => { const s = window.caseState;
        if (failure === 'lost reply') s.lost = true; else s.faults[current] = failure; }, { failure, current });
    await button(page, save).click(); const retry = button(page, 'Retry original casework save'); await expect(retry).toBeEnabled();
    await expect(button(page, 'Refresh saved casework')).toBeDisabled(); await expect(button(page, 'Discard casework draft')).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Checklist & follow-up', exact: true })).toBeDisabled();
    const url = page.url(); await page.getByRole('link', { name: 'Another workflow' }).dispatchEvent('click'); expect(page.url()).toBe(url);
    await page.keyboard.press('Escape'); await expect(retry).toBeVisible();
    expect(await page.evaluate(() => { const e = new Event('beforeunload', { cancelable: true }); dispatchEvent(e); return e.defaultPrevented; })).toBe(true);
    await page.evaluate(() => { window.caseState.faults = {}; }); await retry.press('Enter'); await expect(retry).toBeHidden();
    const writes = await calls(page, 'write'); expect(writes).toHaveLength(2); expect(writes[1]).toEqual(writes[0]);
    expect(await page.evaluate(() => Object.keys(window.caseState.receipts).length)).toBe(1);
    if (kind === 'preset') await expect(region(page).getByLabel('Private staff notes')).toHaveValue('Fictional retained confidential working note.');
    expect(f.errors).toEqual([]);
});
for (const [kind, save, current] of actions) for (const code of [400, 409, 410, 422]) test(`${kind} refused ${code} retains full draft through failed refresh before another save`, async ({ page }) => {
    const f = await fixture(page, kind); await page.evaluate(code => { window.caseState.faults.write = code; }, code); await button(page, save).click();
    await expect(region(page)).toContainText('Your draft is retained'); await expect(button(page, save)).toBeDisabled();
    await page.evaluate(current => { window.caseState.faults[current] = 503; }, current); await button(page, 'Refresh saved casework').click();
    await expect(region(page)).toContainText('remains locked'); await expect(button(page, save)).toBeDisabled();
    await page.evaluate(kind => { const s = window.caseState; s.faults = {}; s.record.version = 3; s.record.office = 'Fictional competing office'; s.preset.version = 3; }, kind);
    await button(page, 'Refresh saved casework').click(); await expect(button(page, save)).toBeEnabled();
    await expect(region(page).getByLabel('Private staff notes')).toHaveValue('Fictional retained confidential working note.');
    if (kind === 'preset') await expect(region(page).getByLabel('Preset name')).toHaveValue('Fictional retained reusable checklist.');
    else { await region(page).getByText('Current saved values', { exact: true }).click(); await expect(region(page)).toContainText('Fictional competing office'); }
    await button(page, save).click(); await expect(button(page, 'Retry original casework save')).toBeHidden();
    const writes = await calls(page, 'write'); expect(writes).toHaveLength(2); expect(writes[1].body).toEqual({ ...writes[0].body, version: 3 }); expect(f.errors).toEqual([]);
});
for (const [kind, save, current] of actions) for (const phase of ['write', 'current']) for (const code of [403, 404]) test(`${kind} ${phase} denial ${code} clears every private draft and capture`, async ({ page }) => {
    const f = await fixture(page, kind); await page.evaluate(({ phase, current, code }) => { window.caseState.faults[phase === 'write' ? 'write' : current] = code; }, { phase, current, code });
    await button(page, save).click(); const status = region(page).getByRole('alert'); await expect(status).toContainText('Private casework details have been cleared'); await expect(status).toBeFocused();
    await expect(region(page).getByRole('textbox')).toHaveCount(0); await expect(region(page)).not.toContainText('Fictional retained'); await expect(region(page)).not.toContainText('upstream');
    expect(await page.evaluate(() => !!document.querySelector('[data-private-confirmation-pending]'))).toBe(false); expect(f.errors).toEqual([]);
});
for (const [kind, save, current] of actions) for (const phase of ['write', 'current']) test(`${kind} late ${phase} cannot restore a replaced editor or begin another read`, async ({ page }) => {
    const f = await fixture(page, kind); const stage = phase === 'write' ? 'write' : current;
    await page.evaluate(stage => window.caseState.pause(stage), stage); const before = (await calls(page, current)).length;
    await button(page, save).click(); await expect.poll(() => calls(page, stage).then(items => items.length)).toBeGreaterThan(phase === 'write' ? 0 : before);
    const observed = (await calls(page, current)).length; await page.locator('#casework').evaluate(e => e.replaceChildren());
    await page.evaluate(stage => window.caseState.release[stage](), stage); await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(page.locator('#casework')).toBeEmpty(); expect(await calls(page, current)).toHaveLength(observed); expect(f.errors).toEqual([]);
});
test('an old casework form cannot save after a current read replaces its fields', async ({ page }) => {
    const f = await fixture(page); const old = await region(page).locator('form').first().elementHandle();
    await button(page, 'Refresh saved casework').click(); await expect(button(page, 'Refresh saved casework')).toBeEnabled();
    await old.evaluate(e => e.dispatchEvent(new Event('submit', { cancelable: true }))); expect(await calls(page, 'write')).toEqual([]); expect(f.errors).toEqual([]);
});
test('page exit prevents a detached uncertain retry from writing again', async ({ page }) => {
    const f = await fixture(page); await page.evaluate(() => { window.caseState.lost = true; }); await button(page, 'Save casework').click();
    const old = await button(page, 'Retry original casework save').elementHandle(); await page.evaluate(() => dispatchEvent(new Event('pagehide'))); await old.evaluate(e => e.click());
    expect(await calls(page, 'write')).toHaveLength(1); await expect(region(page).getByRole('textbox')).toHaveCount(0); expect(f.errors).toEqual([]);
});
for (const code of [401, 403, 404, 503]) test(`owner guidance ${code} clears old values and handles private reload locally`, async ({ page }) => {
    const f = await fixture(page, 'casework', false); const own = page.getByRole('region', { name: 'Application next steps', exact: true });
    await page.evaluate(code => { window.caseState.faults.guidance = code; }, code); await own.getByRole('button', { name: 'Reload next steps' }).click();
    await expect(own.getByRole('alert')).toBeFocused(); await expect(own).not.toContainText('Fictional original next step'); await expect(own).not.toContainText('upstream');
    if (code === 503) { await page.evaluate(() => { window.caseState.faults = {}; window.caseState.record.next_step = 'Fictional refreshed owner step.'; });
        await own.getByRole('button', { name: 'Reload next steps' }).click(); await expect(own).toContainText('Fictional refreshed owner step.'); }
    else await expect(own.getByRole('button', { name: 'Reload next steps' })).toHaveCount(0);
    await expect(own).not.toContainText('staff note'); expect(f.errors).toEqual([]);
});
test('closing an owner guidance reload suppresses its delayed private reply', async ({ page }) => {
    const f = await fixture(page, 'casework', false); const own = page.getByRole('region', { name: 'Application next steps', exact: true });
    await page.evaluate(() => window.caseState.pause('guidance')); await own.getByRole('button', { name: 'Reload next steps' }).click();
    await page.getByRole('button', { name: 'Next steps', exact: true }).click(); await page.evaluate(() => window.caseState.release.guidance());
    await expect(own).toBeHidden(); await expect(page.locator('.admission-guidance')).toBeEmpty(); expect(f.errors).toEqual([]);
});
for (const staff of [false, true]) test(`${staff ? 'staff save' : 'owner guidance'} supports keyboard recovery and 320-pixel doubled-text reflow`, async ({ page }) => {
    const f = await fixture(page, 'casework', staff); const scope = staff ? region(page) : page.getByRole('region', { name: 'Application next steps', exact: true });
    await page.evaluate(staff => { if (staff) window.caseState.lost = true; else window.caseState.faults.guidance = 503; }, staff);
    await scope.getByRole('button', { name: staff ? 'Save casework' : 'Reload next steps', exact: true }).click();
    const retry = scope.getByRole('button', { name: staff ? 'Retry original casework save' : 'Reload next steps', exact: true }); await expect(retry).toBeEnabled();
    await page.setViewportSize({ width: 320, height: 1100 }); const initial = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize));
    const root = await page.locator('html').evaluate(e => parseFloat(getComputedStyle(e).fontSize));
    await page.locator('html').evaluate((e, size) => e.style.setProperty('font-size', `${size * 2}px`, 'important'), root);
    await expect.poll(() => retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(initial * 2);
    expect((await new AxeBuilder({ page }).include(staff ? '#record-drawer' : 'main').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await scope.evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true); await retry.scrollIntoViewIfNeeded();
    await page.screenshot({ path: `/tmp/etsis-casework-${staff ? 'staff' : 'owner'}-recovery.png` }); await page.evaluate(() => { window.caseState.faults = {}; }); await retry.press('Enter');
    if (staff) await expect(retry).toBeHidden(); else await expect(scope).toContainText('Your next steps');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
});

for (const [kind, save] of actions) test(`${kind} mismatched current identity clears the private editor`, async ({ page }) => {
    const f = await fixture(page, kind); await page.evaluate(kind => { window.caseState[kind === 'preset' ? 'mismatchPreset' : 'mismatchCurrent'] = true; }, kind);
    await button(page, save).click(); await expect(region(page).getByRole('alert')).toContainText('details have been cleared');
    await expect(region(page).getByRole('textbox')).toHaveCount(0); expect(f.errors).toEqual([]);
});
test('a failed optional preset library refresh leaves the accepted save complete and the working draft intact', async ({ page }) => {
    const f = await fixture(page, 'preset'); await page.evaluate(() => { window.caseState.faults.library = 503; });
    await button(page, 'Save preset').click(); await expect(region(page)).toContainText('The preset was saved');
    await expect(button(page, 'Retry original casework save')).toBeHidden(); await expect(button(page, 'Save preset')).toBeEnabled();
    await expect(region(page).getByLabel('Private staff notes')).toHaveValue('Fictional retained confidential working note.');
    expect(await calls(page, 'write')).toHaveLength(1); expect(f.errors).toEqual([]);
});
for (const code of [403, 404]) test(`queue denial ${code} removes applicant names and old opening controls`, async ({ page }) => {
    const f = await fixture(page, 'queue'); const old = await page.getByRole('button', { name: 'Open application', exact: true }).elementHandle();
    await page.evaluate(code => { window.caseState.faults.queue = code; }, code); await page.getByRole('button', { name: 'Refresh queue', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('Private admissions queue details and filters have been cleared');
    await expect(page.locator('#casework')).not.toContainText('Fictional Queue applicant');
    await old.evaluate(e => e.click()); expect(await page.evaluate(() => window.caseState.opened)).toEqual([]); expect(f.errors).toEqual([]);
});
test('late queue results cannot restore a replaced private worklist', async ({ page }) => {
    const f = await fixture(page, 'queue'); await page.evaluate(() => window.caseState.pause('queue')); await page.getByRole('button', { name: 'Refresh queue', exact: true }).click();
    await expect.poll(() => calls(page, 'queue').then(rows => rows.length)).toBe(2); await page.locator('#casework').evaluate(e => e.replaceChildren());
    await page.evaluate(() => window.caseState.release.queue()); await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(page.locator('#casework')).toBeEmpty(); expect(f.errors).toEqual([]);
});

test('ordinary casework refresh and save both preserve a separate unsaved preset draft', async ({ page }) => {
    const f = await fixture(page, 'preset'); await button(page, 'Refresh saved casework').click();
    await expect(region(page).getByLabel('Preset name')).toHaveValue('Fictional retained reusable checklist.');
    await button(page, 'Save casework').click(); await expect(region(page)).toContainText('separate unsaved preset draft is still open');
    await expect(region(page).getByLabel('Preset name')).toHaveValue('Fictional retained reusable checklist.');
    expect((await calls(page, 'write')).every(call => call.url.endsWith('/casework/'))).toBe(true); expect(f.errors).toEqual([]);
});
test('an unsaved preset alone guards closure and requires deliberate local discard', async ({ page }) => {
    const f = await fixture(page, 'preset'); await region(page).getByLabel('Private staff notes').fill('Fictional original staff note.');
    await region(page).getByLabel('Next step shown to applicant').fill('Fictional original next step.');
    await page.getByRole('button', { name: 'Checklist & follow-up', exact: true }).click(); await expect(region(page)).toBeVisible();
    await expect(region(page)).toContainText('Save or discard the preset draft');
    page.once('dialog', dialog => dialog.dismiss()); await button(page, 'Back to checklist draft').click();
    await expect(region(page).getByLabel('Preset name')).toHaveValue('Fictional retained reusable checklist.');
    page.once('dialog', dialog => dialog.accept()); await button(page, 'Back to checklist draft').click();
    await expect(region(page).getByLabel('Preset name')).toHaveCount(0); expect(await calls(page, 'write')).toEqual([]); expect(f.errors).toEqual([]);
});

for (const queue of [false, true]) test(`${queue ? 'staff queue' : 'owner guidance'} page exit clears private values and rejects a late read`, async ({ page }) => {
    const f = await fixture(page, queue ? 'queue' : 'casework', queue), stage = queue ? 'queue' : 'guidance';
    const scope = queue ? page.locator('#casework') : page.locator('.admission-guidance');
    await page.evaluate(stage => window.caseState.pause(stage), stage);
    await scope.getByRole('button', { name: queue ? 'Refresh queue' : 'Reload next steps', exact: true }).click();
    await expect.poll(() => calls(page, stage).then(rows => rows.length)).toBe(2);
    await page.evaluate(() => dispatchEvent(new Event('pagehide'))); await page.evaluate(stage => window.caseState.release[stage](), stage);
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(scope).not.toContainText(queue ? 'Fictional Queue applicant' : 'Fictional original next step');
    expect(await calls(page, stage)).toHaveLength(2); expect(f.errors).toEqual([]);
});

test('a different application cannot replace the selected owner checklist', async ({ page }) => {
    const f = await fixture(page, 'casework', false);
    const own = page.getByRole('region', { name: 'Application next steps', exact: true });
    await page.evaluate(() => {
        window.caseState.record.application_id = 'different';
        window.caseState.record.next_step = 'Private other guidance.';
    });
    await own.getByRole('button', { name: 'Reload next steps' }).press('Enter');
    await expect(own.getByRole('alert')).toBeFocused();
    await expect(own).not.toContainText('Fictional original next step');
    await expect(own).not.toContainText('Private other guidance.');
    await expect(own.getByRole('button')).toHaveCount(0);
    expect(await calls(page, 'write')).toEqual([]);
    expect(f.errors).toEqual([]);
});

test('required checklist navigation uses the office date, keeps ties in order and excludes staff and optional work', async ({ page }) => {
    const f = await fixture(page, 'casework', false);
    const own = page.getByRole('region', { name: 'Application next steps', exact: true });
    const reload = own.getByRole('button', { name: 'Reload next steps' });
    await expect(own).toContainText('due today (2026-12-05)');
    await page.evaluate(() => {
        const items = window.caseState.record.items;
        const base = items[0];
        items.push(...[
            { label: 'Staff only', visible: false, due_on: '2026-01-01' },
            { label: 'Optional', needed: false, due_on: '2026-02-01' },
            { label: 'Received item', status: 'received', due_on: '2026-03-01' },
            { label: 'No date', due_on: '' },
            { label: 'First $& item', due_on: '2026-12-04' },
            { label: 'Second item', due_on: '2026-12-04' },
        ].map((item, index) => ({ ...base, ...item, key: 'extra-' + index })));
    });
    await reload.press('Enter');
    await expect(own).toContainText('pending on your checklist: 4');
    await expect(own).not.toContainText('Staff only');
    await expect(own).toContainText('due date has passed (2026-12-04)');
    const next = own.getByRole('button', { name: /^Review pending item/ });
    await expect(next).toHaveAccessibleName('Review pending item: First $& item');
    await next.press('Enter');
    await expect(own.getByRole('heading', { name: 'First $& item' })).toBeFocused();
    await page.setViewportSize({ width: 320, height: 920 });
    const original = await calls(page, 'guidance');
    for (const [index, label] of ['Second item', 'Fictional public item', 'No date'].entries()) {
        await own.getByRole('button', { name: 'Next pending requirement: ' + label, exact: true }).press('Enter');
        const heading = own.getByRole('heading', { name: label, exact: true });
        await expect(heading).toBeFocused();
        await expect(heading).toHaveAccessibleDescription('Pending requirement ' + (index + 2) + ' of 4 in due date order');
    }
    await own.getByRole('button', { name: 'Previous pending requirement: Fictional public item' }).press('Space');
    const item = own.getByRole('heading', { name: 'Fictional public item' });
    await expect(item).toBeFocused();
    await item.locator('..').getByRole('button', { name: 'Return to pending requirements' }).press('Enter');
    await expect(next).toBeFocused();
    expect(await calls(page, 'guidance')).toEqual(original);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.evaluate(() => { window.caseState.today = '2026-12-03'; });
    await reload.click(); await expect(own).toContainText('next listed due date is 2026-12-04');
    await page.evaluate(() => { window.caseState.record.items = [window.caseState.record.items[4]]; });
    await reload.click(); await expect(next).toHaveAccessibleName('Review pending item: No date');
    await expect(own).not.toContainText('due date');
    await expect(own).toContainText('Pending requirement 1 of 1 in checklist order');
    await page.evaluate(() => { window.caseState.stage = 'withdrawn'; });
    await reload.click(); await expect(next).toHaveCount(0);
    expect(await calls(page, 'write')).toEqual([]);
    expect(f.errors).toEqual([]);
});

for (const key of ['today', 'due_on']) test(`invalid checklist date ${key} clears guidance`, async ({ page }) => {
    const f = await fixture(page, 'casework', false);
    const own = page.getByRole('region', { name: 'Application next steps', exact: true });
    await page.evaluate(key => {
        const target = key === 'today' ? window.caseState : window.caseState.record.items[0];
        target[key] = '2026-02-29';
    }, key);
    await own.getByRole('button', { name: 'Reload next steps' }).click();
    await expect(own.getByRole('alert')).toBeFocused();
    await expect(own).not.toContainText('Fictional public item');
    await expect(own.getByRole('button')).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

test('reloading applicant guidance cannot transfer focus from a hidden item to a different item with the same label', async ({ page }) => {
    const f = await fixture(page, 'casework', false);
    const guide = page.getByRole('region', { name: 'Application next steps', exact: true });
    await guide.getByRole('button', { name: /^Review pending item/ }).press('Enter');
    await expect(guide.getByRole('heading', { name: 'Fictional public item', exact: true })).toBeFocused();
    await page.evaluate(() => {
        const oldItem = window.caseState.record.items[0];
        window.caseState.record.items = [{ ...oldItem, visible: false }, {
            ...oldItem, key: 'replacement', instructions: 'A different visible instruction.',
        }];
    });
    await guide.getByRole('button', { name: 'Reload next steps', exact: true }).press('Enter');
    await expect(guide.getByRole('heading', { name: 'Your next steps', exact: true })).toBeFocused();
    await expect(guide).toContainText('A different visible instruction.');
    await expect(guide).not.toContainText('Fictional original instructions.');
    expect(f.errors).toEqual([]);
});

test('a pending withdrawal from an earlier account directs the current owner to admissions', async ({ page }) => {
    await fixture(page, 'casework', false);
    const own = page.getByRole('region', { name: 'Application next steps', exact: true });
    await page.evaluate(() => { window.caseState.progress = { withdrawal_pending: true, withdrawal_contact_office: true }; });
    await own.getByRole('button', { name: 'Reload next steps' }).press('Enter');
    await expect(own).toContainText('Contact admissions for help with this application.');
    await expect(own.getByRole('button', { name: 'Open withdrawal request' })).toHaveCount(0);
    await expect(own.getByRole('button', { name: /^Review pending item/ })).toHaveCount(0);
    expect(await calls(page, 'write')).toEqual([]);
});
