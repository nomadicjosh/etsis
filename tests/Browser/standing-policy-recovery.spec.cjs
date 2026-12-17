const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, policy, band, id } = require('./support/standing-proposal-fixture.cjs');
async function open(page) {
    const state = await fixture(page); await policy(page);
    await expect(page.getByLabel('Minimum institutional GPA credits', { exact: true })).toBeVisible(); return state;
}
async function prepared(page) {
    const state = await open(page); await band(page, 0);
    await page.getByLabel('Enable default institutional GPA proposals', { exact: true }).check();
    await page.getByLabel('Minimum institutional GPA credits', { exact: true }).fill('3.000');
    await page.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional private standing policy rationale.');
    return state;
}
async function preview(page) {
    await page.getByRole('button', { name: 'Review proposal policy', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Publish proposal policy', exact: true })).toBeEnabled();
}
async function cleared(page) {
    await expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    expect(await page.locator('#drawer-body').innerText()).not.toMatch(/Fictional private|Fictional <Arts>|Fictional <Good>/);
    await expect(page.getByRole('button', { name: 'Publish proposal policy', exact: true })).toHaveCount(0);
}
test('a substituted standing policy receipt clears the earlier private publication and draft', async ({ page }) => {
    const state = await open(page);
    const operation = id(410);
    state.publish({ publication_id: operation, rules: state.rules });
    await page.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional private standing draft.');
    await page.getByRole('button', { name: 'Find a saved standing policy publication', exact: true }).click();
    const input = page.getByLabel('Standing policy publication reference', { exact: true });
    await input.fill(id(411));
    await input.press('Enter');
    await expect(page.getByRole('alert')).toContainText('No saved standing policy publication matches');
    await expect(input).toHaveValue(id(411));
    state.damage = { stage: 'policy_receipt', change: result => { result.publication_id = id(412); } };
    await input.fill(operation);
    await input.press('Enter');
    await cleared(page);
    expect(state.requests.filter(request => request.stage === 'publish')).toHaveLength(0);
});
const lookup = async (page, stage) => {
    if (stage === 'definition') {
        await page.getByRole('button', { name: 'Add GPA band', exact: true }).click();
        await page.getByRole('button', { name: 'Choose standing definition', exact: true }).click();
    } else await page.getByRole('button', { name: stage === 'program' ? 'Add program policy' : 'Add academic-level policy', exact: true }).click();
};
for (const stage of ['definition', 'program', 'academic_level']) test(`${stage} lookup retries its exact page and retains unfinished default inputs`, async ({ page }) => {
    const state = await open(page), offset = state.requests.length;
    await page.getByLabel('Minimum institutional GPA credits', { exact: true }).fill('');
    await page.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional private unfinished lookup draft.');
    state.faults[stage] = 503; await lookup(page, stage);
    await page.getByRole('button', { name: 'Retry standing policy read', exact: true }).click();
    const choose = page.getByRole('button', { name: stage === 'definition' ? 'Choose standing definition' : 'Use this policy target', exact: true });
    await expect(choose.first()).toBeEnabled();
    const calls = state.requests.slice(offset).filter(call => call.stage === stage); expect(calls).toHaveLength(2); expect(calls[1].data).toEqual(calls[0].data);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByLabel('Minimum institutional GPA credits', { exact: true })).toHaveValue('');
    await expect(page.getByLabel('Reason for policy publication', { exact: true })).toHaveValue('Fictional private unfinished lookup draft.'); expect(state.errors).toEqual([]);
});
for (const amount of ['', '0']) test(`policy context refresh preserves the raw ${amount === '' ? 'empty' : 'zero'} GPA and optional load draft`, async ({ page }) => {
    const state = await open(page);
    await page.getByLabel('Minimum institutional GPA credits', { exact: true }).fill(amount);
    await page.getByLabel('GPA basis', { exact: true }).selectOption('term');
    await page.getByLabel('Require a selected load determination', { exact: true }).check();
    await page.getByLabel('Minimum registered credits (inclusive)', { exact: true }).fill('0');
    await page.getByLabel('Maximum registered credits (optional, inclusive)', { exact: true }).fill('');
    await page.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional private retained optional load rationale.');
    state.faults.view = 503; await page.getByRole('button', { name: 'Refresh policy version', exact: true }).click();
    await page.getByRole('button', { name: 'Retry standing policy read', exact: true }).click();
    await expect(page.getByLabel('Minimum institutional GPA credits', { exact: true })).toHaveValue(amount);
    await expect(page.getByLabel('GPA basis', { exact: true })).toHaveValue('term');
    await expect(page.getByLabel('Minimum registered credits (inclusive)', { exact: true })).toHaveValue('0');
    await expect(page.getByLabel('Maximum registered credits (optional, inclusive)', { exact: true })).toHaveValue(''); expect(state.errors).toEqual([]);
});

test('failed comparison repeats the same rules, source version and reason without publishing', async ({ page }) => {
    const state = await prepared(page); state.faults.review = 503;
    await page.getByRole('button', { name: 'Review proposal policy', exact: true }).click();
    await page.getByRole('button', { name: 'Retry standing policy comparison', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Publish proposal policy', exact: true })).toBeEnabled();
    const calls = state.requests.filter(call => call.stage === 'review'); expect(calls).toHaveLength(2); expect(calls[1].data).toEqual(calls[0].data);
    expect(state.accepted).toBe(0); expect(state.errors).toEqual([]);
});
for (const stage of ['view', 'definition', 'program', 'academic_level', 'review', 'publish']) test(`${stage} denial clears nested standing policy state`, async ({ page }) => {
    const state = ['review', 'publish'].includes(stage) ? await prepared(page) : await open(page);
    if (stage === 'publish') await preview(page);
    state.faults[stage] = 403;
    if (['definition', 'program', 'academic_level'].includes(stage)) await lookup(page, stage);
    else await page.getByRole('button', { name: { view: 'Refresh policy version', review: 'Review proposal policy', publish: 'Publish proposal policy' }[stage], exact: true }).click();
    await cleared(page); expect(state.accepted).toBe(0); expect(state.errors).toEqual([]);
});
for (const [stage, key] of [['view', 'version'], ['view', 'rules'], ['review', 'version'], ['review', 'rules'], ['review', 'reason'], ['publish', 'publication_id'], ['publish', 'version']]) {
    test(`mismatched ${stage} ${key} cannot advance standing policy recovery`, async ({ page }) => {
        const state = await prepared(page); if (stage === 'publish') await preview(page);
        state.damage = { stage, change: result => {
            if (key === 'version') result.version = stage === 'view' ? -1 : result.version + 1;
            else if (key === 'rules') result.rules.minimum_gpa_credits_milli = stage === 'view' ? -1 : 999;
            else if (key === 'reason') result.reason = 'Fictional another policy instruction.';
            else result.publication_id = id(999);
        } };
        await page.getByRole('button', { name: { view: 'Refresh policy version', review: 'Review proposal policy', publish: 'Publish proposal policy' }[stage], exact: true }).click();
        await cleared(page); expect(state.accepted).toBe(stage === 'publish' ? 1 : 0); expect(state.errors).toEqual([]);
    });
}

test('lost accepted publication locks navigation and preserves a later publication through exact original retry', async ({ page }) => {
    const state = await prepared(page); await preview(page); state.lost = true;
    await page.getByRole('button', { name: 'Publish proposal policy', exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    for (const label of ['Keep editing', 'Refresh policy version', 'Back to record']) await expect(page.getByRole('button', { name: label, exact: true })).toBeDisabled();
    await page.keyboard.press('Escape'); await page.locator('#record-drawer .btn-close').click(); await expect(retry).toBeVisible();
    await page.locator('.workspace-nav-link[data-workspace="courses"]').evaluate(el => el.click()); await expect(retry).toBeVisible();
    const original = state.requests.find(call => call.stage === 'publish').data;
    state.publish({ ...original, publication_id: id(900), rules: { ...original.rules, minimum_gpa_credits_milli: 6000 } });
    await retry.press('Enter'); await expect(page.locator('#drawer-body')).toContainText('Publication 1 confirms the original instruction.');
    const writes = state.requests.filter(call => call.stage === 'publish'); expect(writes).toHaveLength(2); expect(writes[1].data).toEqual(original);
    expect(state.version).toBe(2); expect(state.rules.minimum_gpa_credits_milli).toBe(6000);
    state.faults.view = 503; await page.getByRole('button', { name: 'Review current standing policy', exact: true }).click();
    await page.getByRole('button', { name: 'Retry standing policy read', exact: true }).click();
    await expect(page.getByLabel('Minimum institutional GPA credits', { exact: true })).toHaveValue('6.000'); expect(state.accepted).toBe(2); expect(state.errors).toEqual([]);
});

test('definite refusal retains the draft for explicit current evidence and a fresh publication proof', async ({ page }) => {
    const state = await prepared(page); await preview(page); state.faults.publish = 409;
    await page.getByRole('button', { name: 'Publish proposal policy', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Publish proposal policy', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Refresh policy version', exact: true }).click();
    await expect(page.getByLabel('Reason for policy publication', { exact: true })).toHaveValue('Fictional private standing policy rationale.');
    await preview(page); await page.getByRole('button', { name: 'Publish proposal policy', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review current standing policy', exact: true })).toBeVisible();
    const writes = state.requests.filter(call => call.stage === 'publish'); expect(writes[1].data.publication_id).not.toBe(writes[0].data.publication_id); expect(state.errors).toEqual([]);
});

for (const kind of ['definition', 'program', 'academic_level']) test(`${kind} lookup stops at fifty manual pages`, async ({ page }) => {
    const state = await open(page), offset = state.requests.length; state.many = kind; await lookup(page, kind);
    const label = kind === 'definition' ? 'More definitions' : 'More policy targets';
    for (let index = 0; index < 49; index++) {
        await page.getByRole('button', { name: label, exact: true }).click();
        await expect.poll(() => state.requests.slice(offset).filter(call => call.stage === kind).length).toBe(index + 2);
    }
    await page.getByRole('button', { name: label, exact: true }).click(); await expect(page.locator('#drawer-body')).toContainText('page limit was reached');
    expect(state.requests.slice(offset).filter(call => call.stage === kind)).toHaveLength(50); expect(state.errors).toEqual([]);
});

test('a retired accepted definition reply and reattached editor cannot replace a current denied refresh', async ({ page }) => {
    const state = await prepared(page);
    await page.getByLabel('Reason for policy publication', { exact: true }).evaluate(el => { window.retiredStandingPolicyForm = el.form; });
    state.pause('definition'); await page.getByRole('button', { name: 'Choose standing definition', exact: true }).click();
    await page.getByRole('button', { name: 'Back to record', exact: true }).click(); state.faults.view = 403;
    await page.getByRole('button', { name: 'Refresh policy version', exact: true }).click(); await cleared(page);
    const response = page.waitForResponse(r => r.url().endsWith('/definitions/')); state.release.definition(); await (await response).finished();
    await page.evaluate(() => { document.querySelector('#drawer-body').append(retiredStandingPolicyForm); retiredStandingPolicyForm.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })); retiredStandingPolicyForm.remove(); });
    await cleared(page); expect(state.accepted).toBe(0); expect(state.errors).toEqual([]);
});
for (const stage of ['view', 'review', 'program']) test(`closing a pending standing policy ${stage} retires its reply`, async ({ page }) => {
    const state = stage === 'review' ? await prepared(page) : await open(page); state.pause(stage);
    if (stage === 'program') await lookup(page, stage);
    else await page.getByRole('button', { name: stage === 'view' ? 'Refresh policy version' : 'Review proposal policy', exact: true }).click();
    await page.locator('#record-drawer .btn-close').click(); await expect(page.locator('#record-drawer')).toBeHidden();
    const response = page.waitForResponse(r => stage === 'view' ? r.url().endsWith('/proposal-policy/') : stage === 'review' ? r.url().endsWith('/proposal-policy/review/') : r.url().endsWith('/targets/'));
    state.release[stage](); await (await response).finished();
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    expect(await page.locator('#drawer-body').innerText()).not.toContain('Fictional private'); expect(state.accepted).toBe(0); expect(state.errors).toEqual([]);
});

test('standing publication recovery has visible keyboard focus, doubled text and 320-pixel reflow', async ({ page }) => {
    const state = await prepared(page); await preview(page); state.lost = true;
    await page.getByRole('button', { name: 'Publish proposal policy', exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    const normal = await retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize));
    await page.setViewportSize({ width: 320, height: 1000 }); await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await expect.poll(() => retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(normal * 1.95);
    await page.keyboard.press('Tab'); await retry.focus(); expect(await retry.evaluate(el => el.matches(':focus-visible'))).toBe(true); await retry.scrollIntoViewIfNeeded();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await page.locator('#record-drawer').screenshot({ path: '/tmp/etsis-standing-policy-recovery-phone.png' });
    await retry.press('Enter'); await expect(page.getByRole('button', { name: 'Review current standing policy', exact: true })).toBeVisible();
    expect(state.requests.filter(call => call.stage === 'publish').every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(state.errors).toEqual([]);
});

for (const kind of ['definition', 'program', 'academic_level']) test(`${kind} search and older page return with the raw query and nested draft`, async ({ page }) => {
    const state = await open(page), rows = Array.from({ length: 23 }, (_, n) => ({ id: id(100 + n), code: `FICT.${n}`, title: `Fictional choice ${n}`, active: true }));
    if (kind === 'definition') state.definitions = rows; else state.targets[kind] = rows;
    await page.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional private retained search reason.');
    await lookup(page, kind);
    const find = kind === 'definition' ? 'Find a standing definition' : 'Find a program or academic level';
    await page.getByLabel(find, { exact: true }).fill('  FICT  '); await page.getByLabel(find, { exact: true }).press('Enter');
    state.faults[kind] = 503;
    await page.getByRole('button', { name: kind === 'definition' ? 'More definitions' : 'More policy targets', exact: true }).click();
    await page.getByRole('button', { name: 'Retry standing policy read', exact: true }).click();
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    if (kind === 'definition') await page.getByRole('button', { name: 'Choose standing definition', exact: true }).click(); else await lookup(page, kind);
    await expect(page.getByLabel(find, { exact: true })).toHaveValue('  FICT  ');
    await expect(page.getByRole('button', { name: kind === 'definition' ? 'Previous definitions' : 'Previous policy targets', exact: true })).toBeEnabled();
    const reads = state.requests.filter(call => call.stage === kind); expect(reads.slice(-3).every(call => call.data.after === id(119) && call.data.search === 'FICT')).toBe(true);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByLabel('Reason for policy publication', { exact: true })).toHaveValue('Fictional private retained search reason.'); expect(state.errors).toEqual([]);
});

test('reattaching a revised standing policy preview cannot submit its obsolete publication', async ({ page }) => {
    const state = await prepared(page); await preview(page);
    await page.getByRole('button', { name: 'Publish proposal policy', exact: true }).evaluate(el => { window.retiredStandingPolicyPreview = el.parentElement; });
    await page.getByRole('button', { name: 'Keep editing', exact: true }).click(); await expect(page.getByLabel('Reason for policy publication', { exact: true })).toBeFocused();
    await page.evaluate(() => { document.querySelector('#drawer-body').append(retiredStandingPolicyPreview); retiredStandingPolicyPreview.querySelector('button').click(); retiredStandingPolicyPreview.remove(); });
    expect(state.requests.some(call => call.stage === 'publish')).toBe(false); expect(state.accepted).toBe(0); expect(state.errors).toEqual([]);
});
