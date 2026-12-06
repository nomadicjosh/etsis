'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, standing, id, reflow } = require('./support/standing-proposal-fixture.cjs');
const click = (page, name) => page.getByRole('button', { name, exact: true }).click();
const body = page => page.locator('#drawer-body');
async function library(page) {
    await page.goto('/admin/workspace/students/');
    await click(page, 'Configure academic standing definitions');
}
async function editor(page, create = false) {
    const state = await fixture(page); await library(page);
    if (create) await click(page, 'Add definition'); else await page.getByRole('button', { name: 'Edit definition', exact: true }).first().click();
    await page.getByLabel('Code', { exact: true }).fill(' f.new ');
    await page.getByLabel('Name', { exact: true }).fill('  Fictional private label draft  ');
    await page.getByLabel('Available for new decisions', { exact: true }).uncheck(); return state;
}
async function draft(page) {
    await expect(page.getByLabel('Code', { exact: true })).toHaveValue(' f.new ');
    await expect(page.getByLabel('Name', { exact: true })).toHaveValue('  Fictional private label draft  ');
    await expect(page.getByLabel('Available for new decisions', { exact: true })).not.toBeChecked();
}
async function cleared(page) {
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page).locator('input,textarea')).toHaveCount(0);
    expect(await body(page).innerText()).not.toMatch(/Fictional private|Fictional <Good>/);
}

for (const kind of ['library', 'choice']) test(`${kind} lookup retries its exact raw search and page`, async ({ page }) => {
    const state = await fixture(page);
    state.definitions = Array.from({ length: 23 }, (_, n) => ({ id: id(100 + n), code: `T.${n}`, title: `Fictional ${n}`, active: true, version: 1 }));
    if (kind === 'library') await library(page); else { await standing(page); await click(page, 'Add period'); }
    await click(page, 'More definitions');
    const stage = kind === 'library' ? 'definition' : 'choice'; state.faults[stage] = 503;
    const input = page.getByLabel('Find a standing', { exact: true }); await input.fill('  T.22  '); await body(page).getByRole('button', { name: 'Search', exact: true }).click();
    await expect(input).toHaveValue('  T.22  '); await click(page, 'Retry standing definition read');
    const calls = state.requests.filter(call => call.stage === stage).slice(-2); expect(calls[0].data).toEqual(calls[1].data);
    await expect(page.getByRole('button', { name: kind === 'library' ? 'Edit definition' : 'Use standing', exact: true })).toHaveCount(1);
    expect(state.errors).toEqual([]);
});

for (const kind of ['create', 'edit']) test(`lost ${kind} receipt locks the original instruction and preserves a later label through exact retry`, async ({ page }) => {
    const state = await editor(page, kind === 'create'); state.definitionLost = true;
    await click(page, 'Save definition');
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    await draft(page); await expect(page.getByLabel('Name', { exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Cancel', exact: true })).toBeDisabled();
    const original = state.requests.find(call => call.stage === 'definition_save').data;
    const receipt = state.definitionReceipts.get(original.operation_id), row = state.definitions.find(item => item.id === receipt.definition.id);
    row.title = 'Fictional later accepted label'; row.version++;
    await page.keyboard.press('Escape'); await click(page, 'Close record'); await expect(retry).toBeVisible();
    await page.getByRole('button', { name: 'Configure academic standing definitions', exact: true }).evaluate(el => el.click());
    await expect(retry).toBeVisible(); await retry.click();
    await expect(body(page)).toContainText('This receipt confirms the original save');
    await expect(body(page)).not.toContainText('Fictional later accepted label');
    const writes = state.requests.filter(call => call.stage === 'definition_save'); expect(writes).toHaveLength(2); expect(writes[1].data).toEqual(original);
    expect(state.definitionReceipts.size).toBe(1); expect(row.title).toBe('Fictional later accepted label');
    state.faults.definition_current = 503; await click(page, 'Read current standing definition'); await click(page, 'Retry standing definition read');
    await expect(body(page)).toContainText('Fictional later accepted label');
    const reads = state.requests.filter(call => call.stage === 'definition_current'); expect(reads.at(-1).data).toEqual(reads.at(-2).data);
    expect(state.errors).toEqual([]);
});

test('failed or stale saves retain the raw draft until explicit current-version comparison', async ({ page }) => {
    const state = await editor(page); state.definitions[0].title = 'Fictional newer source'; state.definitions[0].version = 2;
    await click(page, 'Save definition'); await expect(page.getByRole('button', { name: 'Save definition', exact: true })).toBeDisabled(); await draft(page);
    state.faults.definition_current = 503; await click(page, 'Compare current definition'); await click(page, 'Retry standing definition read');
    await expect(body(page)).toContainText('Fictional newer source'); await expect(body(page)).toContainText('Fictional private label draft');
    await click(page, 'Keep my draft with this current version'); await draft(page); await click(page, 'Save definition');
    await expect(body(page)).toContainText('Standing definition saved');
    const writes = state.requests.filter(call => call.stage === 'definition_save'); expect(writes.at(-1).data.version).toBe(2);
    expect(writes.at(-1).data.operation_id).not.toBe(writes[0].data.operation_id); expect(state.definitionReceipts.size).toBe(1); expect(state.errors).toEqual([]);
});

test('comparison preserves deliberately empty required fields and replaces them only on an explicit choice', async ({ page }) => {
    const state = await editor(page); await page.getByLabel('Code', { exact: true }).fill(''); await page.getByLabel('Name', { exact: true }).fill('');
    await click(page, 'Compare current definition'); await click(page, 'Keep my draft with this current version');
    await expect(page.getByLabel('Code', { exact: true })).toHaveValue(''); await expect(page.getByLabel('Name', { exact: true })).toHaveValue('');
    await click(page, 'Save definition'); expect(state.definitionReceipts.size).toBe(0);
    await click(page, 'Compare current definition'); await click(page, 'Replace my draft with current values');
    await expect(page.getByLabel('Code', { exact: true })).toHaveValue('REVIEW');
    await expect(page.getByLabel('Name', { exact: true })).toHaveValue('Fictional academic review'); expect(state.errors).toEqual([]);
});

for (const stage of ['definition', 'choice', 'definition_current', 'definition_save']) test(`${stage} denied access clears the complete private task`, async ({ page }) => {
    let state;
    if (stage === 'definition') { state = await fixture(page); state.faults.definition = 403; await library(page); }
    else if (stage === 'choice') { state = await fixture(page); await standing(page); await page.getByLabel('Reason for change', { exact: true }).fill('Fictional private standing draft'); state.faults.choice = 403; await click(page, 'Add period'); }
    else { state = await editor(page); state.faults[stage] = 403; await click(page, stage === 'definition_current' ? 'Compare current definition' : 'Save definition'); }
    await cleared(page); expect(state.definitionReceipts.size).toBe(0); expect(state.errors).toEqual([]);
});

for (const [stage, field] of [['definition', 'version'], ['choice', 'active'], ['definition_current', 'id'], ['definition_save', 'operation_id'], ['definition_save', 'version'], ['definition_save', 'title']]) {
    test(`mismatched ${stage} ${field} cannot authorize library or save recovery`, async ({ page }) => {
        let state;
        if (stage === 'definition') { state = await fixture(page); state.damage = { stage, change: result => { result.items[0].version = -1; } }; await library(page); }
        else if (stage === 'choice') { state = await fixture(page); await standing(page); state.damage = { stage, change: result => { result.items[0].active = false; } }; await click(page, 'Add period'); }
        else {
            state = await editor(page); state.damage = { stage, change: result => {
                if (stage === 'definition_current') result.id = id(999);
                else if (field === 'operation_id') result.operation_id = id(999);
                else if (field === 'version') result.definition.version++;
                else result.definition.title = 'Fictional borrowed label';
            } };
            await click(page, stage === 'definition_current' ? 'Compare current definition' : 'Save definition');
        }
        await cleared(page); expect(state.errors).toEqual([]);
    });
}

for (const stage of ['definition', 'choice']) test(`${stage} late success and obsolete reattached controls cannot replace a newer task`, async ({ page }) => {
    const state = await fixture(page);
    if (stage === 'definition') await library(page); else { await standing(page); await click(page, 'Add period'); }
    const target = page.getByRole('button', { name: stage === 'definition' ? 'Edit definition' : 'Use standing', exact: true }).first();
    await target.evaluate(el => { window.oldDefinitionControl = el; }); state.pause(stage);
    await click(page, 'Refresh standing definitions');
    await expect.poll(() => state.requests.filter(call => call.stage === stage).length).toBe(2);
    await click(page, 'Close record'); state.release[stage]();
    await expect(page.locator('#record-drawer')).not.toBeVisible();
    await click(page, 'Configure academic standing definitions');
    const before = state.requests.length;
    await page.evaluate(() => { document.querySelector('#drawer-body').append(window.oldDefinitionControl); window.oldDefinitionControl.click(); window.oldDefinitionControl.remove(); });
    expect(state.requests).toHaveLength(before); await expect(page.getByLabel('Name', { exact: true })).toHaveCount(0); expect(state.errors).toEqual([]);
});

for (const stage of ['definition', 'choice']) test(`${stage} manual continuation is bounded at fifty pages`, async ({ page }) => {
    const state = await fixture(page); state.many = stage;
    if (stage === 'definition') await library(page); else { await standing(page); await click(page, 'Add period'); }
    for (let n = 0; n < 50; n++) await click(page, 'More definitions');
    await expect(body(page)).toContainText('page limit was reached'); expect(state.requests.filter(call => call.stage === stage)).toHaveLength(50); expect(state.errors).toEqual([]);
});

test('manual standing selection and nested definition return preserve dates, policy reference and reason', async ({ page }) => {
    const state = await fixture(page); await standing(page); await click(page, 'Propose from current GPA');
    await page.getByLabel('Effective from', { exact: true }).fill('2026-12-01');
    await page.getByLabel('Policy reference (optional)', { exact: true }).fill('Fictional retained policy');
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional retained reason');
    await click(page, 'Change standing'); await page.getByRole('button', { name: 'Use standing', exact: true }).first().click();
    await expect(page.getByLabel('Effective from', { exact: true })).toHaveValue('2026-12-01');
    await click(page, 'Definitions'); await click(page, 'Back');
    await expect(page.getByLabel('Policy reference (optional)', { exact: true })).toHaveValue('Fictional retained policy');
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional retained reason'); expect(state.errors).toEqual([]);
});

test('pending definition save and read recovery reflow with enlarged text, visible focus and keyboard access', async ({ page }) => {
    const state = await editor(page, true); state.definitionLost = true;
    await page.setViewportSize({ width: 320, height: 1000 }); await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    const save = page.getByRole('button', { name: 'Save definition', exact: true }); await save.focus(); await save.press('Enter');
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    await reflow(page);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await page.screenshot({ path: '/tmp/etsis-standing-definition-recovery-phone.png' });
    await retry.focus(); await retry.press('Enter'); await expect(body(page).locator('h3').first()).toBeFocused();
    state.faults.definition_current = 503; await click(page, 'Read current standing definition');
    await expect(body(page).getByRole('alert')).toBeFocused();
    await click(page, 'Retry standing definition read'); await reflow(page);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(state.errors).toEqual([]);
});

test('a refused new definition can be corrected and saved with a new operation while keeping its draft', async ({ page }) => {
    const state = await editor(page, true); state.faults.definition_save = 422;
    await click(page, 'Save definition'); await draft(page);
    await expect(page.getByRole('button', { name: 'Save definition', exact: true })).toBeDisabled();
    await page.getByLabel('Name', { exact: true }).fill('Fictional corrected label');
    await click(page, 'Keep editing definition');
    await expect(page.getByLabel('Name', { exact: true })).toHaveValue('Fictional corrected label');
    await click(page, 'Save definition'); await expect(body(page)).toContainText('Standing definition saved');
    const writes = state.requests.filter(call => call.stage === 'definition_save'); expect(writes).toHaveLength(2);
    expect(writes[1].data.operation_id).not.toBe(writes[0].data.operation_id); expect(state.definitionReceipts.size).toBe(1); expect(state.errors).toEqual([]);
});
