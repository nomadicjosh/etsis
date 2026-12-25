'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, standing, id, reflow } = require('./support/standing-proposal-fixture.cjs');
const click = (page, name) => page.getByRole('button', { name, exact: true }).click();
const body = page => page.locator('#drawer-body');
async function prepared(page) {
    const state = await fixture(page); await standing(page);
    await click(page, 'Propose from current GPA');
    await page.getByLabel('Effective from', { exact: true }).fill('2026-11-26');
    await page.getByLabel('Effective through', { exact: true }).fill('2026-12-01');
    await page.getByLabel('Policy reference (optional)', { exact: true }).fill('Fictional private handbook.');
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional private standing draft.'); return state;
}
async function draft(page) {
    await expect(page.getByLabel('Effective from', { exact: true })).toHaveValue('2026-11-26');
    await expect(page.getByLabel('Effective through', { exact: true })).toHaveValue('2026-12-01');
    await expect(page.getByLabel('Policy reference (optional)', { exact: true })).toHaveValue('Fictional private handbook.');
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional private standing draft.');
}
async function cleared(page) {
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page).locator('input,textarea')).toHaveCount(0);
    expect(await body(page).innerText()).not.toMatch(/Alex|Example|S-FICTIONAL|Fictional private|Fictional full time|Fictional <Good>/);
}
async function loadPage(page) {
    await click(page, 'Choose recorded load determination');
    await page.getByRole('button', { name: 'Use this posting term', exact: true }).first().click();
}
for (const stage of ['standing_view', 'terms', 'loads', 'calculate', 'standing_review', 'standing_history']) {
    test(`${stage} temporary read failure retries exact evidence without saving or losing a draft`, async ({ page }) => {
        const state = stage === 'standing_view' ? await fixture(page) : await prepared(page);
        state.faults[stage] = 503;
        if (stage === 'standing_view') { await standing(page); await click(page, 'Retry academic standing read'); }
        else if (stage === 'terms') { await click(page, 'Choose proposal term'); await click(page, 'Retry standing evidence read'); await click(page, 'Back to academic standing'); await draft(page); }
        else if (stage === 'loads') { await loadPage(page); await click(page, 'Retry standing evidence read'); await click(page, 'Back to academic standing'); await draft(page); }
        else if (stage === 'calculate') { await click(page, 'Propose from current GPA'); await click(page, 'Retry standing calculation'); await draft(page); }
        else if (stage === 'standing_review') { await click(page, 'Review changes'); await expect(body(page)).toContainText('comparison could not be read'); await draft(page); await click(page, 'Review changes'); }
        else { await click(page, 'Standing history'); await click(page, 'Retry standing history read'); await click(page, 'Back to academic standing'); await draft(page); }
        const calls = state.requests.filter(call => call.stage === stage).slice(-2);
        expect(calls).toHaveLength(2); expect(calls[1].data).toEqual(calls[0].data);
        expect(state.standingReceipts.size).toBe(0); expect(state.errors).toEqual([]);
    });
}
for (const stage of ['standing_view', 'terms', 'loads', 'calculate', 'standing_review', 'standing_history']) {
    test(`${stage} authority loss clears private evidence and allows only a fresh opening`, async ({ page }) => {
        const state = stage === 'standing_view' ? await fixture(page) : await prepared(page); state.faults[stage] = 403;
        if (stage === 'standing_view') await standing(page);
        else if (stage === 'terms') await click(page, 'Choose proposal term');
        else if (stage === 'loads') await loadPage(page);
        else await click(page, { calculate: 'Propose from current GPA', standing_review: 'Review changes', standing_history: 'Standing history' }[stage]);
        await cleared(page);
        if (stage !== 'standing_view') {
            await click(page, 'Reopen academic standing');
            await expect(body(page)).toContainText('S-FICTIONAL');
            await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('');
            await expect(page.getByLabel('Effective from', { exact: true })).toHaveCount(0);
        }
        expect(state.standingReceipts.size).toBe(0); expect(state.errors).toEqual([]);
    });
}

test('posting-term query and cursor recover independently from retained-load pages and keep raw search drafts', async ({ page }) => {
    const state = await prepared(page);
    await click(page, 'Choose proposal term'); await click(page, 'More posting terms');
    // Faults apply to the next request the fixture receives, so wait until each continuation page has loaded.
    await expect(page.getByRole('button', { name: 'Previous posting terms', exact: true })).toBeVisible();
    const input = page.getByLabel('Find a posting term', { exact: true }); await input.fill('  TERM.22  ');
    state.faults.terms = 503; await click(page, 'Search posting terms');
    await expect(input).toHaveValue('  TERM.22  '); await click(page, 'Retry standing evidence read');
    await expect(page.getByRole('button', { name: 'Use this posting term', exact: true })).toHaveCount(1);
    await click(page, 'Back to academic standing'); await draft(page);
    await loadPage(page); await click(page, 'More determinations');
    await expect(page.getByRole('button', { name: 'Previous determinations', exact: true })).toBeVisible();
    const before = state.requests.filter(call => call.stage === 'loads').at(-1).data;
    state.faults.loads = 503; await click(page, 'Refresh these determinations'); await click(page, 'Retry standing evidence read');
    expect(state.requests.filter(call => call.stage === 'loads').at(-1).data).toEqual(before);
    await click(page, 'Back to academic standing'); await click(page, 'Choose recorded load determination');
    await expect(page.getByRole('button', { name: 'Use this determination', exact: true })).toHaveCount(2);
    await click(page, 'Back to academic standing'); await click(page, 'Choose proposal term');
    await expect(input).toHaveValue('  TERM.22  ');
    await click(page, 'Use this posting term'); await click(page, 'Propose from current GPA'); await draft(page);
    expect(state.errors).toEqual([]);
});

test('zero unclassified retained load is selectable without substituting a current load', async ({ page }) => {
    const state = await fixture(page);
    state.loadCredits = 0; state.loadClassification = null;
    state.damage = { stage: 'loads', change: result => { result.items.forEach(item => { item.credits_milli = 0; item.enrollment_count = 0; item.classification = null; }); } };
    await standing(page); await loadPage(page);
    await expect(body(page)).toContainText('0.000');
    await page.getByRole('button', { name: 'Use this determination', exact: true }).first().click();
    await expect(body(page)).toContainText('0.000');
    await click(page, 'Propose from current GPA');
    expect(state.requests.find(call => call.stage === 'calculate').data.load_id).toBe(id(411));
    expect(state.errors).toEqual([]);
});

for (const [stage, damage] of [
    ['terms', data => { data.after = id(999); }],
    ['terms', data => { data.search = 'different'; }],
    ['terms', data => { data.pursuit_id = id(999); }],
    ['loads', data => { data.student_id = id(999); }],
    ['loads', data => { data.pursuit_id = id(999); }],
    ['loads', data => { data.term_id = id(999); }],
    ['loads', data => { data.after = id(999); }],
    ['standing_review', data => { data.student_id = id(999); }],
    ['standing_review', data => { data.pursuit_id = id(999); }],
    ['standing_history', data => { data.student_id = id(999); }],
    ['standing_history', data => { data.pursuit_id = id(999); }],
    ['standing_history', data => { data.cursor = 'different'; }],
    ['standing_history', data => { data.items[0].kind = 'unknown'; }],
    ['terms', data => { data.items[0].starts_on = '2026-02-30'; }],
    ['terms', data => { data.items[1].id = data.items[0].id; }],
    ['loads', data => { data.items[0].term.id = id(999); }],
    ['loads', data => { data.items[0].classification.code = 'PART'; }],
    ['loads', data => { data.items[0].classification.min_credits_milli--; }],
    ['loads', data => { data.items[0].credits_milli--; }],
    ['loads', data => { data.items[0].enrollment_count = 0; }],
    ['loads', data => { data.items[0].as_of_date = '2026-06-01'; }],
    ['loads', data => { delete data.items[0].policy.definition; }],
    ['calculate', data => { data.proposal.term_id = id(999); }],
    ['calculate', data => { data.proposal.token = ''; }],
    ['calculate', data => { data.gpa_milli = -1; }],
    ['calculate', data => { delete data.assessment; }],
    ['calculate', data => { data.assessment = { basis: 'term', term_code: 'Fictional borrowed term.' }; }],
    ['standing_review', data => { data.reason = 'Fictional borrowed instruction.'; }],
    ['standing_review', data => { data.after = []; }],
    ['standing_history', data => { data.items[0].proposal.policy_version = -1; }],
]) test(`mismatched ${stage} evidence ${damage.toString()} cannot enter review or restore a draft`, async ({ page }) => {
    const state = await prepared(page); state.damage = { stage, change: damage };
    if (stage === 'terms') await click(page, 'Choose proposal term');
    else if (stage === 'loads') await loadPage(page);
    else await click(page, { calculate: 'Propose from current GPA', standing_review: 'Review changes', standing_history: 'Standing history' }[stage]);
    await cleared(page); expect(state.standingReceipts.size).toBe(0); expect(state.errors).toEqual([]);
});

for (const status of [200, 403]) test(`retired calculation ${status} cannot override a later selected posting term or its retained draft`, async ({ page }) => {
    const state = await prepared(page); state.pause('calculate'); if (status !== 200) state.faults.calculate = status;
    const before = state.requests.filter(call => call.stage === 'calculate').length;
    await click(page, 'Propose from current GPA');
    await expect.poll(() => state.requests.filter(call => call.stage === 'calculate').length).toBe(before + 1);
    await click(page, 'Choose proposal term'); await page.getByRole('button', { name: 'Use this posting term', exact: true }).nth(1).click();
    state.release.calculate(); delete state.gates.calculate;
    await click(page, 'Propose from current GPA'); await draft(page);
    await expect(body(page)).toContainText('TERM.1');
    expect(state.errors).toEqual([]);
});

test('retained standing history retries the same cursor and returns to dates, reason and policy reference', async ({ page }) => {
    const state = await prepared(page);
    state.historyPage = data => ({ items: [], next_cursor: data.cursor ? null : 'fictional-private-history-cursor' });
    await click(page, 'Standing history'); state.faults.standing_history = 503;
    await click(page, 'More history'); await click(page, 'Retry standing history read');
    const calls = state.requests.filter(call => call.stage === 'standing_history'); expect(calls.at(-1).data).toEqual(calls.at(-2).data);
    await click(page, 'Back to academic standing'); await draft(page); await click(page, 'Standing history');
    expect(state.requests.filter(call => call.stage === 'standing_history').at(-1).data.cursor).toBe('fictional-private-history-cursor');
    await click(page, 'Previous history'); await expect(page.getByRole('button', { name: 'More history', exact: true })).toBeVisible();
    expect(state.errors).toEqual([]);
});

for (const stage of ['terms', 'loads']) test(`${stage} manual pagination stops at fifty deliberate pages`, async ({ page }) => {
    const state = await prepared(page); state.many = stage;
    if (stage === 'terms') await click(page, 'Choose proposal term'); else await loadPage(page);
    for (let i = 0; i < 50; i++) await click(page, stage === 'terms' ? 'More posting terms' : 'More determinations');
    await expect(body(page)).toContainText('page limit was reached'); expect(state.requests.filter(call => call.stage === stage)).toHaveLength(50);
    await click(page, 'Back to academic standing'); await draft(page); expect(state.errors).toEqual([]);
});

test('obsolete reattached chooser controls and late history cannot replace the active draft', async ({ page }) => {
    const state = await prepared(page);
    await click(page, 'Choose proposal term');
    await page.getByRole('button', { name: 'Use this posting term', exact: true }).first().evaluate(el => { window.oldStandingChoice = el; });
    await click(page, 'Back to academic standing');
    const count = state.requests.length;
    await page.evaluate(() => { document.querySelector('#drawer-body').append(window.oldStandingChoice); window.oldStandingChoice.click(); window.oldStandingChoice.remove(); });
    await draft(page); expect(state.requests).toHaveLength(count);
    state.pause('standing_history'); await click(page, 'Standing history');
    await expect.poll(() => state.requests.filter(call => call.stage === 'standing_history').length).toBe(1);
    await click(page, 'Back to academic standing'); state.release.standing_history(); await draft(page);
    await click(page, 'Close record'); await expect(page.locator('#record-drawer')).not.toBeVisible();
    await standing(page); await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('');
    expect(state.errors).toEqual([]);
});

test('a substituted standing view after confirmation clears the draft and leaves one accepted decision', async ({ page }) => {
    const state = await prepared(page);
    await click(page, 'Review changes');
    state.damage = { stage: 'standing_view', change: data => { data.pursuit_id = id(999); } };
    await click(page, 'Confirm changes');
    await cleared(page);
    expect(state.standingReceipts.size).toBe(1);
    expect(state.requests.filter(call => call.stage === 'standing_commit')).toHaveLength(1);
    expect(state.errors).toEqual([]);
});

test('lost standing confirmation and failed current read retain the exact proof across a later accepted correction', async ({ page }) => {
    const state = await prepared(page); await click(page, 'Review changes'); state.standingLost = true;
    await click(page, 'Confirm changes');
    await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    const original = state.requests.find(call => call.stage === 'standing_commit').data;
    state.rows = [{ ...original.rows[0], starts_on: '2026-12-02', ends_on: null, policy_reference: 'Fictional later correction.' }];
    const later = structuredClone(state.rows); state.faults.standing_view = 503;
    await click(page, 'Retry original request');
    await expect(page.getByRole('button', { name: 'Keep editing', exact: true })).toBeDisabled();
    await click(page, 'Close record'); await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toBeVisible();
    await click(page, 'Retry original request');
    await expect(page.getByLabel('Effective from', { exact: true })).toHaveValue('2026-12-02');
    expect(state.rows).toEqual(later); expect(state.standingReceipts.size).toBe(1);
    const writes = state.requests.filter(call => call.stage === 'standing_commit'); expect(writes).toHaveLength(3);
    writes.forEach(call => expect(call.data).toEqual(original)); expect(state.errors).toEqual([]);
});

for (const change of ['later', 'older', 'wrong pursuit', 'same version with different periods']) {
    test('current standing comparison verifies the original pursuit · ' + change, async ({ page }) => {
        const state = await fixture(page);
        const operation = id(40);
        const original = {
            id: id(9), definition_id: id(12), code: 'GOOD', title: 'Fictional <Good>',
            starts_on: '2026-11-28', ends_on: null, policy_reference: null,
        };
        state.rows = [{ ...original, starts_on: '2026-12-02' }];
        state.damage = { stage: 'standing_view', change: view => {
            view.version = change === 'older' ? 0 : change === 'same version with different periods' ? 1 : 2;
            if (change === 'wrong pursuit') view.pursuit_id = id(404);
        } };
        await page.route('**/standing/receipts/' + operation + '/', route => route.fulfill({ json: {
            student_id: id(1), pursuit_id: id(3), operation_id: operation, status: 'updated',
            version: 1, historical_correction: false, rows: [original],
        } }));
        if (change === 'wrong pursuit') {
            const damage = state.damage;
            state.damage = null;
            await standing(page);
            state.damage = damage;
        } else await standing(page);
        await click(page, 'Find saved standing decision');
        await page.getByRole('textbox', { name: 'Standing decision reference', exact: true }).fill(operation);
        await page.getByRole('textbox', { name: 'Standing decision reference', exact: true }).press('Enter');
        await expect(body(page)).toContainText('2026-11-28');
        await click(page, 'Compare with current academic standing');
        if (change === 'later') {
            const comparison = body(page).getByRole('region', { name: 'Current standing periods', exact: true });
            await expect(comparison.getByRole('heading')).toBeFocused();
            await expect(comparison).toContainText('2026-12-02');
            await expect(comparison).toContainText('Current standing version 2');
            await expect(body(page)).toContainText('2026-11-28');
        } else await cleared(page);
        expect(state.requests.filter(call => call.stage === 'standing_commit')).toEqual([]);
        expect(state.errors).toEqual([]);
    });
}

test('enlarged standing evidence retry supports focus, keyboard input, narrow reflow and accessible errors', async ({ page }) => {
    const state = await prepared(page); await page.setViewportSize({ width: 320, height: 1000 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' }); state.faults.terms = 503;
    await click(page, 'Choose proposal term');
    const alert = body(page).getByRole('alert'); await expect(alert).toBeFocused();
    const retry = page.getByRole('button', { name: 'Retry standing evidence read', exact: true });
    await retry.focus(); await retry.press('Enter');
    await expect(page.getByLabel('Find a posting term', { exact: true })).toBeFocused();
    await reflow(page);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await page.screenshot({ path: '/tmp/etsis-standing-evidence-retry-phone.png' });
    await click(page, 'Back to academic standing'); await draft(page);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(state.errors).toEqual([]);
});

test('recalculation preserves a deliberately unfinished start date and optional empty fields', async ({ page }) => {
    const state = await prepared(page);
    await page.getByLabel('Effective from', { exact: true }).fill('');
    await page.getByLabel('Effective through', { exact: true }).fill('');
    await page.getByLabel('Policy reference (optional)', { exact: true }).fill('');
    state.faults.calculate = 503; await click(page, 'Propose from current GPA'); await click(page, 'Retry standing calculation');
    await expect(page.getByLabel('Effective from', { exact: true })).toHaveValue('');
    await expect(page.getByLabel('Effective through', { exact: true })).toHaveValue('');
    await expect(page.getByLabel('Policy reference (optional)', { exact: true })).toHaveValue('');
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional private standing draft.');
    await click(page, 'Review changes'); expect(state.requests.filter(call => call.stage === 'standing_review')).toHaveLength(0);
    expect(state.errors).toEqual([]);
});

test('a proposal cannot substitute newer load quantities for the selected retained determination', async ({ page }) => {
    const state = await prepared(page); await loadPage(page);
    await page.getByRole('button', { name: 'Use this determination', exact: true }).first().click();
    state.damage = { stage: 'calculate', change: result => { result.load.credits_milli = 1500; } };
    await click(page, 'Propose from current GPA'); await cleared(page);
    expect(state.standingReceipts.size).toBe(0); expect(state.errors).toEqual([]);
});

for (const key of ['student_id', 'pursuit_id']) {
    test('standing refuses a different ' + key + ' before displaying the current program', async ({ page }) => {
        const state = await fixture(page);
        state.damage = { stage: 'standing_view', change: data => { data[key] = id(900); } };
        await standing(page);
        await cleared(page);
        await expect(body(page)).not.toContainText('Fictional Arts');
        expect(state.standingReceipts.size).toBe(0);
        expect(state.errors).toEqual([]);
    });
}
