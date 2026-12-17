const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, enter, preview } = require('./support/enrollment-load-policy-fixture.cjs');
async function clear(page) {
    await expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    expect(await page.locator('#drawer-body').innerText()).not.toMatch(/Fictional documented|Fictional Computing|Full time:|Part time:/);
    await expect(page.getByRole('button', { name: 'Publish policy', exact: true })).toHaveCount(0);
}

test('a substituted saved publication retires the load scope and its private draft', async ({ page }) => {
    const f = await fixture(page);
    const operation = f.id(499);
    f.state.publish({ operation_id: operation, program_id: null, definition: f.bands(8000), reason: 'Fictional publication.' });
    await enter(page);
    await page.getByRole('button', { name: 'Find a saved load policy publication', exact: true }).click();
    const reference = page.getByLabel('Publication reference', { exact: true });
    await reference.fill(f.id(498));
    await reference.press('Enter');
    await expect(page.getByRole('alert')).toContainText('No saved publication matches this reference');
    await expect(reference).toHaveValue(f.id(498));
    f.state.damage = { stage: 'receipt', change: data => { data.program_id = f.program; } };
    await reference.fill(operation);
    await reference.press('Enter');
    await clear(page);
    await expect(page.getByText('Full time: 8 or more credits', { exact: true })).toHaveCount(0);
    expect(f.calls.filter(call => call.stage === 'publish')).toHaveLength(0);
});
for (const amount of ['', '0']) test(`context reload and history retain the raw ${amount === '' ? 'empty' : 'zero'} credit draft`, async ({ page }) => {
    const f = await fixture(page); await enter(page, amount); f.state.faults.view = 503;
    await page.getByRole('button', { name: 'Reload policy evidence', exact: true }).click();
    await page.getByRole('button', { name: 'Retry load-policy read', exact: true }).click();
    await expect(page.getByRole('group', { name: 'Band 2', exact: true }).getByLabel('Minimum credits', { exact: true })).toHaveValue(amount);
    await page.getByRole('button', { name: 'Publication history', exact: true }).click();
    await page.getByRole('button', { name: 'Back', exact: true }).click();
    await expect(page.getByRole('group', { name: 'Band 2', exact: true }).getByLabel('Minimum credits', { exact: true })).toHaveValue(amount);
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional documented institutional policy change.');
    expect(f.state.accepted).toBe(0); expect(f.errors).toEqual([]);
});

test('program search, institution/program drafts and exact history cursor survive all returns', async ({ page }) => {
    const f = await fixture(page); await enter(page); await page.getByRole('button', { name: 'Program policies', exact: true }).click();
    await page.getByLabel('Find a program', { exact: true }).fill('  FICT_%  '); await page.getByLabel('Find a program', { exact: true }).press('Enter');
    await page.getByRole('button', { name: 'More programs', exact: true }).click();
    await page.getByRole('button', { name: /^FICT.NEXT ·/ }).click();
    await page.getByLabel('Use separate program bands', { exact: true }).check(); await enter(page, '5');
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional independent program draft.');
    await page.getByRole('button', { name: 'Program policies', exact: true }).click();
    await expect(page.getByLabel('Find a program', { exact: true })).toHaveValue('  FICT_%  ');
    await expect(page.getByRole('button', { name: 'Previous programs', exact: true })).toBeVisible();
    await page.getByRole('button', { name: /^FICT.NEXT ·/ }).click();
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional independent program draft.');
    await page.getByRole('button', { name: 'Institution policy', exact: true }).click();
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional documented institutional policy change.');
    f.state.empty = true;
    await page.getByRole('button', { name: 'Publication history', exact: true }).click();
    f.state.faults.history = 503; await page.getByRole('button', { name: 'More policy publications', exact: true }).click();
    await page.getByRole('button', { name: 'Retry load-policy read', exact: true }).click();
    await page.getByRole('button', { name: 'Back', exact: true }).click(); await page.getByRole('button', { name: 'Publication history', exact: true }).click();
    const reads = f.calls.filter(call => call.stage === 'history');
    expect(reads.slice(-3).every(call => call.body.cursor === 'opaque+frozen/policy==')).toBe(true);
    await page.getByRole('button', { name: 'Previous policy publications', exact: true }).click();
    await expect(page.getByRole('button', { name: 'More policy publications', exact: true })).toBeEnabled(); expect(f.errors).toEqual([]);
});

for (const stage of ['view', 'programs', 'history', 'review']) test(`${stage} failure has a local exact-request retry`, async ({ page }) => {
    const f = await fixture(page); await enter(page); f.state.faults[stage] = 503;
    await page.getByRole('button', { name: { view: 'Reload policy evidence', programs: 'Program policies', history: 'Publication history', review: 'Review policy' }[stage], exact: true }).click();
    await page.getByRole('button', { name: stage === 'review' ? 'Retry load-policy review' : 'Retry load-policy read', exact: true }).click();
    await expect.poll(() => f.calls.filter(call => call.stage === stage).length).toBeGreaterThanOrEqual(2);
    const reads = f.calls.filter(call => call.stage === stage);
    expect(reads.at(-1).body).toEqual(reads.at(-2).body); expect(f.state.accepted).toBe(0); expect(f.errors).toEqual([]);
});
for (const stage of ['view', 'programs', 'history', 'review', 'publish']) test(`${stage} denial clears all policy drafts and controls`, async ({ page }) => {
    const f = await fixture(page); await enter(page); if (stage === 'publish') await preview(page);
    f.state.faults[stage] = 403;
    await page.getByRole('button', { name: { view: 'Reload policy evidence', programs: 'Program policies', history: 'Publication history', review: 'Review policy', publish: 'Publish policy' }[stage], exact: true }).click();
    await clear(page); expect(f.state.accepted).toBe(0); expect(f.errors).toEqual([]);
});
for (const [stage, key] of [['view', 'program_id'], ['review', 'program_id'], ['review', 'fallback'], ['review', 'definition'], ['publish', 'operation_id'], ['publish', 'version']]) {
    test(`mismatched ${stage} ${key} cannot advance policy recovery`, async ({ page }) => {
        const f = await fixture(page); await enter(page);
        if (stage === 'publish') await preview(page);
        f.state.damage = { stage, change: data => {
            if (key === 'program_id' || key === 'operation_id') data[key] = f.id(999);
            else if (key === 'fallback') data.fallback.position++;
            else if (key === 'definition') data.definition.bands[1].min_credits_milli++;
            else data.version++;
        } };
        await page.getByRole('button', { name: { view: 'Reload policy evidence', review: 'Review policy', publish: 'Publish policy' }[stage], exact: true }).click();
        await clear(page); expect(f.state.accepted).toBe(stage === 'publish' ? 1 : 0); expect(f.errors).toEqual([]);
    });
}

test('lost accepted publication locks navigation and retries its exact command while preserving a later policy', async ({ page }) => {
    const f = await fixture(page); await enter(page); await preview(page); f.state.lost = true;
    await page.getByRole('button', { name: 'Publish policy', exact: true }).press('Enter');
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    for (const label of ['Back to editing', 'Reload policy evidence', 'Program policies']) await expect(page.getByRole('button', { name: label, exact: true })).toBeDisabled();
    await page.keyboard.press('Escape'); await page.locator('#record-drawer .btn-close').click(); await expect(retry).toBeVisible();
    await page.locator('.workspace-nav-link[data-workspace="courses"]').evaluate(el => el.click()); await expect(retry).toBeVisible();
    const first = f.calls.find(call => call.stage === 'publish').body;
    const later = f.state.publish({ ...first, operation_id: f.id(900), definition: f.bands(2000) });
    await retry.press('Enter'); await expect(page.locator('#drawer-body')).toContainText('Publication 2 confirms the original instruction.');
    const writes = f.calls.filter(call => call.stage === 'publish'); expect(writes).toHaveLength(2); expect(writes[1].body).toEqual(first);
    expect(f.view(null).state.position).toBe(later.version); expect(f.state.accepted).toBe(2);
    f.state.faults.view = 503; await page.getByRole('button', { name: 'Review current policy', exact: true }).click();
    await page.getByRole('button', { name: 'Retry load-policy read', exact: true }).click();
    await expect(page.getByRole('group', { name: 'Band 2', exact: true }).getByLabel('Minimum credits', { exact: true })).toHaveValue('2');
    expect(f.state.accepted).toBe(2); expect(f.errors).toEqual([]);
});

test('definite refusal preserves the draft and requires explicit evidence reload and a new review', async ({ page }) => {
    const f = await fixture(page); await enter(page); await preview(page); f.state.faults.publish = 409;
    await page.getByRole('button', { name: 'Publish policy', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Publish policy', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Reload policy evidence', exact: true }).click();
    await expect(page.getByRole('group', { name: 'Band 2', exact: true }).getByLabel('Minimum credits', { exact: true })).toHaveValue('4');
    await preview(page); await page.getByRole('button', { name: 'Publish policy', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review current policy', exact: true })).toBeVisible();
    const writes = f.calls.filter(call => call.stage === 'publish'); expect(writes[1].body.operation_id).not.toBe(writes[0].body.operation_id); expect(f.errors).toEqual([]);
});

for (const stage of ['programs', 'history']) test(`${stage} paging stops after fifty manual pages`, async ({ page }) => {
    const f = await fixture(page); f.state.many = stage;
    await page.getByRole('button', { name: stage === 'programs' ? 'Program policies' : 'Publication history', exact: true }).click();
    const more = stage === 'programs' ? 'More programs' : 'More policy publications';
    for (let index = 0; index < 49; index++) { await page.getByRole('button', { name: more, exact: true }).click(); await expect.poll(() => f.calls.filter(call => call.stage === stage).length).toBe(index + 2); }
    await page.getByRole('button', { name: more, exact: true }).click(); await expect(page.locator('#drawer-body')).toContainText('policy page limit');
    expect(f.calls.filter(call => call.stage === stage)).toHaveLength(50); expect(f.errors).toEqual([]);
});

test('an accepted retired history reply and reattached editor cannot replace a current denied read', async ({ page }) => {
    const f = await fixture(page); await enter(page);
    await page.getByLabel('Reason for change', { exact: true }).evaluate(el => { window.retiredPolicyForm = el.form; });
    f.state.pause('history'); await page.getByRole('button', { name: 'Publication history', exact: true }).click();
    await expect.poll(() => f.calls.filter(call => call.stage === 'history').length).toBe(1);
    await page.getByRole('button', { name: 'Back to editing', exact: true }).click(); f.state.faults.view = 403;
    await page.getByRole('button', { name: 'Reload policy evidence', exact: true }).click(); await clear(page);
    const response = page.waitForResponse(r => r.url().endsWith('/policy/history/')); f.state.release.history(); await (await response).finished();
    await page.evaluate(() => { const form = retiredPolicyForm; document.querySelector('#drawer-body').append(form); form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })); form.remove(); });
    await clear(page); expect(f.calls.some(call => call.stage === 'review')).toBe(false); expect(f.errors).toEqual([]);
});
for (const stage of ['view', 'review', 'history']) test(`closing pending policy ${stage} retires its private result`, async ({ page }) => {
    const f = await fixture(page); await enter(page); f.state.pause(stage);
    await page.getByRole('button', { name: { view: 'Reload policy evidence', review: 'Review policy', history: 'Publication history' }[stage], exact: true }).click();
    await expect.poll(() => f.calls.filter(call => call.stage === stage).length).toBe(stage === 'view' ? 2 : 1);
    await page.locator('#record-drawer .btn-close').click(); await expect(page.locator('#record-drawer')).toBeHidden();
    const response = page.waitForResponse(r => r.url().endsWith(`/policy/${stage}/`)); f.state.release[stage](); await (await response).finished();
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    expect(await page.locator('#drawer-body').innerText()).not.toContain('Fictional documented'); expect(f.state.accepted).toBe(0); expect(f.errors).toEqual([]);
});

test('policy recovery supports doubled text, visible keyboard focus and 320-pixel reflow', async ({ page }) => {
    const f = await fixture(page); await enter(page); await preview(page); f.state.lost = true;
    await page.getByRole('button', { name: 'Publish policy', exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    const normal = await retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize));
    await page.setViewportSize({ width: 320, height: 1000 }); await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await expect.poll(() => retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(normal * 1.95);
    await page.keyboard.press('Tab'); await retry.focus(); expect(await retry.evaluate(el => el.matches(':focus-visible'))).toBe(true);
    await retry.scrollIntoViewIfNeeded();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await page.locator('#record-drawer').screenshot({ path: '/tmp/etsis-load-policy-recovery-phone.png' });
    await retry.press('Enter'); await expect(page.getByRole('button', { name: 'Review current policy', exact: true })).toBeVisible();
    expect(f.calls.filter(call => call.stage === 'publish').every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
});

test('clearing institutional classification publishes an explicit null and current evidence distinguishes that accepted clear', async ({ page }) => {
    const f = await fixture(page); await enter(page);
    await page.getByLabel('Classify enrollment load', { exact: true }).uncheck();
    await preview(page); await expect(page.locator('#drawer-body')).toContainText('Stop assigning a load classification.');
    await page.getByRole('button', { name: 'Publish policy', exact: true }).click();
    await page.getByRole('button', { name: 'Review current policy', exact: true }).click();
    await expect(page.getByLabel('Classify enrollment load', { exact: true })).not.toBeChecked();
    expect(f.view(null).state).toMatchObject({ position: 2, definition: null });
    expect(f.calls.find(call => call.stage === 'publish').body.definition).toBeNull(); expect(f.errors).toEqual([]);
});
for (const invalid of ['excess quantity', 'duplicate code']) test(`${invalid} cannot create a policy comparison`, async ({ page }) => {
    const f = await fixture(page); await enter(page);
    const band = page.getByRole('group', { name: 'Band 2', exact: true });
    if (invalid === 'excess quantity') await band.getByLabel('Minimum credits', { exact: true }).fill('1000.001');
    else await band.getByLabel('Code', { exact: true }).fill('PART');
    await page.getByRole('button', { name: 'Review policy', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Use one to twelve uniquely coded bands');
    expect(f.calls.some(call => call.stage === 'review')).toBe(false); expect(f.errors).toEqual([]);
});

test('a retired program denial cannot clear the newer institution editor and its draft', async ({ page }) => {
    const f = await fixture(page); await enter(page);
    await page.getByRole('button', { name: 'Program policies', exact: true }).click(); f.state.pause('view'); f.state.faults.view = 403;
    await page.getByRole('button', { name: /^FICT.UG ·/ }).click();
    await expect.poll(() => f.calls.filter(call => call.stage === 'view').length).toBe(2);
    await page.getByRole('button', { name: 'Program policies', exact: true }).click();
    await page.getByRole('button', { name: 'Institution policy', exact: true }).click();
    const response = page.waitForResponse(r => r.url().endsWith('/policy/view/')); f.state.release.view(); await (await response).finished();
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional documented institutional policy change.');
    await expect(page.getByLabel('Classify enrollment load', { exact: true })).toBeChecked(); expect(f.errors).toEqual([]);
});

for (const [stage, damage] of [['programs', 'identity'], ['programs', 'cycle'], ['history', 'version'], ['history', 'cycle']]) test(`invalid ${stage} ${damage} clears the selected policy workspace`, async ({ page }) => {
    const f = await fixture(page);
    if (damage === 'cycle') await page.getByRole('button', { name: stage === 'programs' ? 'Program policies' : 'Publication history', exact: true }).click();
    f.state.damage = { stage, change: (data, body) => {
        if (damage === 'identity') data.items[0].id = '../another-program';
        else if (damage === 'version') data.items[0].version = 0;
        else if (stage === 'programs') data.next_after = body.after;
        else data.next_cursor = body.cursor;
    } };
    await page.getByRole('button', { name: damage === 'cycle' ? stage === 'programs' ? 'More programs' : 'More policy publications' : stage === 'programs' ? 'Program policies' : 'Publication history', exact: true }).click();
    await clear(page); expect(f.state.accepted).toBe(0); expect(f.errors).toEqual([]);
});

test('reattaching a revised publication preview cannot submit its retired command', async ({ page }) => {
    const f = await fixture(page); await enter(page); await preview(page);
    await page.getByRole('button', { name: 'Publish policy', exact: true }).evaluate(el => { window.retiredPolicyPreview = el.parentElement; });
    await page.getByRole('button', { name: 'Back to editing', exact: true }).click();
    await expect(page.getByLabel('Reason for change', { exact: true })).toBeFocused();
    await page.evaluate(() => { document.querySelector('#drawer-body').append(retiredPolicyPreview); retiredPolicyPreview.querySelector('button').click(); retiredPolicyPreview.remove(); });
    expect(f.calls.some(call => call.stage === 'publish')).toBe(false); expect(f.state.accepted).toBe(0); expect(f.errors).toEqual([]);
});
