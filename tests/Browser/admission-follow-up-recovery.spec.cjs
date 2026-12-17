const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const path = require('node:path');
const labels = require('./support/admission-labels.cjs');
const recovery = require('./admission-recovery-setup.cjs');
const panel = page => page.getByRole('region', { name: 'Application correction requests', exact: true });
const button = (page, name) => panel(page).getByRole('button', { name, exact: true });
const calls = (page, stage) => page.evaluate(stage => window.followState.calls.filter(call => call.stage === stage), stage);
const actions = [['request', false, 'Send request'], ['cancel', false, 'Cancel request'], ['close', true, 'Reply and close follow-up']];
async function fixture(page, action = 'request', staff = false) {
    const markup = `<!doctype html><html lang="en"><head><title>Fictional application follow-up</title></head><body>
        <main class="container py-4"><h1>Fictional application</h1><a href="#other">Another workflow</a>
        ${staff ? '<aside id="record-drawer" class="offcanvas offcanvas-end" tabindex="-1" aria-labelledby="record-title"><h2 id="record-title">Fictional application</h2><button class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close record"></button>' : ''}
        <div id="requests" class="${staff ? 'offcanvas-body' : ''}"></div>${staff ? '</aside>' : ''}</main></body></html>`;
    await page.route('**/follow-up-browser-fixture/', route => route.fulfill({ contentType: 'text/html', body: markup }));
    await page.goto('/follow-up-browser-fixture/');
    await page.addStyleTag({ path: path.resolve('public/assets/vendor/bootstrap.min.css') });
    await page.addScriptTag({ path: path.resolve('public/assets/vendor/bootstrap.bundle.min.js') });
    await recovery(page); await labels(page, 'admission-change-labels');
    await page.addScriptTag({ path: path.resolve('public/assets/js/admission-change-requests.js') });
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    await page.evaluate(({ action, staff }) => {
        const node = (tag, attributes = {}, ...children) => {
            const e = document.createElement(tag);
            for (const [key, value] of Object.entries(attributes)) {
                if (['value', 'hidden', 'disabled', 'required', 'readonly'].includes(key)) e[key === 'readonly' ? 'readOnly' : key] = value;
                else e.setAttribute(key, value);
            }
            e.append(...children.flat().filter(value => value !== null)); return e;
        };
        const row = { id: '01K00000000000000000000021', area: 'program', status: 'requested', version: 0, message: 'Fictional original request.',
            resolution: null, created_at: '2026-12-05T10:00:00Z', resolved_at: null, application_changed: false, owner_changed: false };
        const s = window.followState = { calls: [], faults: {}, gates: {}, release: {}, receipts: {}, lost: false,
            items: action === 'request' ? [] : [row], older: [{ ...row, id: '01K00000000000000000000011', message: 'Fictional older request.' }], revision: 0, status: 'submitted' };
        s.pause = stage => { s.gates[stage] = new Promise(resolve => { s.release[stage] = () => { delete s.gates[stage]; resolve(); }; }); };
        const editor = window.createAdmissionChangeRequests({ node, task: run => Promise.resolve().then(run),
            request: async (url, method, body) => {
                const stage = method === 'POST' ? 'write' : 'current';
                s.calls.push({ stage, url, body: structuredClone(body || {}) }); if (s.gates[stage]) await s.gates[stage];
                if (s.faults[stage]) throw Object.assign(new Error('Fictional private upstream diagnostic.'), { status: s.faults[stage] });
                if (stage === 'write') {
                    const intent = JSON.stringify({ url, body });
                    if (!s.receipts[intent]) {
                        if (url.endsWith('/request/')) s.items.unshift({ ...row, id: body.request_id, area: body.area, message: body.message });
                        else { const item = [...s.items, ...s.older].find(item => item.id === body.request_id);
                            item.status = url.endsWith('/cancel/') ? 'cancelled' : 'closed'; item.version = 1;
                            item.resolution = body.message; item.resolved_at = '2026-12-05T10:01:00Z'; }
                        const item = [...s.items, ...s.older].find(item => item.id === body.request_id);
                        s.receipts[intent] = { application_id: '01K00000000000000000000001',
                            application_revision: body.application_revision, area: item.area,
                            id: item.id, status: item.status, version: item.version };
                    }
                    if (s.lost) { s.lost = false; throw Object.assign(new Error('Fictional lost accepted reply.'), { status: 503 }); }
                    return s.receipts[intent];
                }
                if (s.malformed) return { items: [{ message: 'Fictional unverified private reply.' }] };
                const items = (url.includes('after=') ? s.older : s.items).filter(item =>
                    (item.status !== 'requested') === url.includes('finished=1'));
                return structuredClone({ application_id: '01K00000000000000000000001', channel: staff ? 'staff' : 'owner',
                    finished: url.includes('finished=1'), after: new URL(url, location.origin).searchParams.get('after'),
                    items, next_after: items.length === 10 ? items.at(-1).id : null,
                    application_revision: s.revision, application_status: s.status, new_id: `01K0000000000000000000003${s.revision}`,
                    requestable_areas: staff ? [] :
                        (s.areas || ['program', 'entry_term', 'checklist', 'documents', 'answers'])
                            .filter(area => s.status === 'submitted' || s.status === 'accepted' && area === 'entry_term')
                            .filter(area => !s.items.some(item => item.area === area && item.status === 'requested')),
                    areas: s.areas || ['program', 'entry_term', 'checklist', 'documents', 'answers'], ...s.override });
            } });
        if (staff) bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('record-drawer')).show();
        window.followEditor = editor.mount(document.getElementById('requests'), '01K00000000000000000000001', { staff });
    }, { action, staff });
    return { errors };
}
async function open(page) {
    await page.getByRole('button', { name: 'Application correction requests', exact: true }).click();
    await expect(button(page, 'Refresh requests')).toBeEnabled();
}
async function draft(page, action) {
    await open(page);
    if (action !== 'cancel') await panel(page).getByLabel(action === 'close' ? 'Reply visible to the applicant' : 'Describe the correction you would like', { exact: true }).fill('Fictional retained follow-up wording.');
}
for (const [action, staff, label] of actions) for (const phase of ['lost reply', 'failed current read']) test(`${action} exact recovery survives ${phase} and blocks competing navigation`, async ({ page }) => {
    const s = await fixture(page, action, staff); await draft(page, action);
    await page.evaluate(phase => { if (phase === 'lost reply') window.followState.lost = true; else window.followState.faults.current = 409; }, phase);
    await button(page, label).click(); await expect(button(page, 'Retry captured action')).toBeEnabled();
    await expect(button(page, 'Refresh requests')).toBeDisabled(); await expect(button(page, 'Closed requests')).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Application correction requests', exact: true })).toBeDisabled();
    expect(await page.evaluate(() => !!document.querySelector('[data-private-confirmation-pending]'))).toBe(true);
    const url = page.url(); await page.getByRole('link', { name: 'Another workflow' }).dispatchEvent('click'); expect(page.url()).toBe(url);
    expect(await page.evaluate(() => { const event = new Event('beforeunload', { cancelable: true }); dispatchEvent(event); return event.defaultPrevented; })).toBe(true);
    if (staff) { await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeVisible(); }
    await page.evaluate(() => { window.followState.faults = {}; }); await button(page, 'Retry captured action').press('Enter');
    await expect(panel(page)).toContainText('Follow-up saved.'); await expect(button(page, 'Retry captured action')).toBeHidden();
    const writes = await calls(page, 'write'); expect(writes).toHaveLength(2); expect(writes[1]).toEqual(writes[0]);
    expect(await page.evaluate(() => Object.keys(window.followState.receipts).length)).toBe(1); expect(s.errors).toEqual([]);
});
for (const [action, staff, label] of actions) for (const code of [400, 409, 410, 422]) test(`${action} definite ${code} requires fresh state and retains its original target and draft`, async ({ page }) => {
    const s = await fixture(page, action, staff); await draft(page, action);
    await page.evaluate(code => { window.followState.faults.write = code; }, code); await button(page, label).click();
    await expect(panel(page)).toContainText('Your draft is retained'); await expect(button(page, label)).toBeDisabled();
    await expect(button(page, 'Retry captured action')).toBeHidden();
    await page.evaluate(() => { window.followState.faults.current = 503; }); await button(page, 'Refresh requests').click();
    await expect(panel(page)).toContainText('could not be refreshed'); await expect(button(page, label)).toBeDisabled();
    await page.evaluate(() => { window.followState.faults = {}; window.followState.revision = 2; }); await button(page, 'Refresh requests').click();
    if (action !== 'cancel') await expect(panel(page).getByRole('textbox').last()).toHaveValue('Fictional retained follow-up wording.');
    await button(page, label).click(); await expect(panel(page)).toContainText('Follow-up saved.');
    const writes = await calls(page, 'write'); expect(writes).toHaveLength(2);
    expect(writes[1].body).toEqual({ ...writes[0].body, application_revision: 2, ...(action === 'request' ? { request_id: '01K00000000000000000000032' } : {}) });
    expect(s.errors).toEqual([]);
});
for (const phase of ['initial', 'write', 'current']) for (const code of [401, 403, 404]) test(`${phase} denial ${code} clears requests, drafts and pending state`, async ({ page }) => {
    const s = await fixture(page, 'close', true);
    if (phase === 'initial') { await page.evaluate(code => { window.followState.faults.current = code; }, code); await page.getByRole('button', { name: 'Application correction requests', exact: true }).click(); }
    else { await draft(page, 'close'); await page.evaluate(({ phase, code }) => { window.followState.faults[phase] = code; }, { phase, code }); await button(page, 'Reply and close follow-up').click(); }
    await expect(panel(page).getByRole('alert')).toContainText('no longer available'); await expect(panel(page).getByRole('alert')).toBeFocused();
    await expect(panel(page).getByRole('textbox')).toHaveCount(0); await expect(panel(page)).not.toContainText('Fictional original request');
    await expect(panel(page)).not.toContainText('upstream'); expect(await page.evaluate(() => !!document.querySelector('[data-private-confirmation-pending]'))).toBe(false);
    expect(s.errors).toEqual([]);
});
for (const staff of [false, true]) for (const phase of ['initial', 'write', 'current']) test(`${staff ? 'staff' : 'owner'} late ${phase} cannot restore an inactive surface or start a follow-up read`, async ({ page }) => {
    const action = staff ? 'close' : 'request', s = await fixture(page, action, staff);
    if (phase !== 'initial') await draft(page, action);
    await page.evaluate(phase => window.followState.pause(phase === 'initial' ? 'current' : phase), phase);
    if (phase === 'initial') await page.getByRole('button', { name: 'Application correction requests', exact: true }).click();
    else await button(page, staff ? 'Reply and close follow-up' : 'Send request').click();
    await expect.poll(() => calls(page, phase === 'write' ? 'write' : 'current').then(calls => calls.length)).toBeGreaterThan(phase === 'current' ? 1 : 0);
    const before = (await calls(page, 'current')).length;
    if (staff) await page.locator('#record-drawer').evaluate(e => e.classList.remove('show'));
    else await page.locator('#requests').evaluate(e => e.replaceChildren());
    await page.evaluate(phase => window.followState.release[phase === 'initial' ? 'current' : phase](), phase);
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    expect(await calls(page, 'current')).toHaveLength(before); expect(s.errors).toEqual([]);
});
test('a refused reply never moves to a newer request and its unsent text remains available', async ({ page }) => {
    const s = await fixture(page, 'close', true); await draft(page, 'close');
    await page.evaluate(() => { const s = window.followState; s.faults.write = 409; s.items = [{ ...s.items[0], id: '01K00000000000000000000022', message: 'Fictional newer request.' }]; });
    await button(page, 'Reply and close follow-up').click(); await button(page, 'Refresh requests').click();
    await expect(panel(page)).toContainText('original follow-up is no longer open');
    await expect(panel(page).getByLabel('Unsent follow-up message')).toHaveValue('Fictional retained follow-up wording.');
    await expect(panel(page).getByLabel('Reply visible to the applicant')).toHaveValue(''); expect(await calls(page, 'write')).toHaveLength(1); expect(s.errors).toEqual([]);
});
test('keyboard paging protects a staff draft and rejects a repeated request on a later page', async ({ page }) => {
    const s = await fixture(page, 'close', true);
    await page.evaluate(() => {
        const state = window.followState;
        state.items = Array.from({ length: 10 }, (_, index) => ({
            ...state.items[0], id: '01K000000000000000000000' + (21 - index),
        }));
    });
    await open(page);
    const draft = panel(page).getByLabel('Reply visible to the applicant').first();
    await draft.fill('Fictional reply on the first page.');
    await page.evaluate(() => { window.followState.faults.current = 503; });
    await button(page, 'Next').press('Enter');
    await expect(panel(page).getByText(/Requests could not be refreshed/)).toBeFocused();
    await expect(draft).toHaveValue('Fictional reply on the first page.');
    await page.evaluate(() => { window.followState.faults = {}; });
    await button(page, 'Next').press('Enter');
    const first = panel(page).locator('[data-request-topic]').first();
    await expect(first).toBeFocused();
    await expect(draft).toHaveValue('');
    await button(page, 'Previous').press('Enter');
    await expect(first).toBeFocused();
    await expect(draft).toHaveValue('Fictional reply on the first page.');
    await page.evaluate(() => { window.followState.older = [window.followState.items[0]]; });
    await button(page, 'Next').press('Enter');
    await expect(panel(page).getByText(/These requests are no longer available/)).toBeFocused();
    await expect(panel(page).locator('textarea')).toHaveCount(0);
    expect(await calls(page, 'write')).toEqual([]);
    expect(s.errors).toEqual([]);
});

test('accepted recovery refreshes the same later page before enabling another reply', async ({ page }) => {
    const s = await fixture(page, 'close', true);
    await page.evaluate(() => {
        const state = window.followState;
        state.items = Array.from({ length: 10 }, (_, index) => ({
            ...state.items[0], id: '01K000000000000000000000' + (21 - index),
        }));
    });
    await open(page); await button(page, 'Next').click();
    await panel(page).getByLabel('Reply visible to the applicant').fill('Fictional older-page reply.');
    await page.evaluate(() => { window.followState.faults.current = 503; }); await button(page, 'Reply and close follow-up').click();
    await expect(button(page, 'Retry captured action')).toBeEnabled(); await page.evaluate(() => { window.followState.faults = {}; });
    await button(page, 'Retry captured action').click(); await expect(panel(page)).toContainText('Follow-up saved.');
    expect((await calls(page, 'current')).slice(-2).every(call => call.url.includes('after=01K00000000000000000000012'))).toBe(true);
    expect((await calls(page, 'write')).every(call => call.body.request_id === '01K00000000000000000000011')).toBe(true); expect(s.errors).toEqual([]);
});
test('detached composer and cancellation controls cannot issue new writes', async ({ page }) => {
    const s = await fixture(page, 'cancel'); await open(page);
    const cancel = await button(page, 'Cancel request').elementHandle(); const form = await panel(page).locator('form').elementHandle();
    await button(page, 'Refresh requests').click(); await expect(button(page, 'Refresh requests')).toBeEnabled();
    await cancel.evaluate(e => e.click()); await form.evaluate(e => e.dispatchEvent(new Event('submit', { cancelable: true })));
    expect(await calls(page, 'write')).toEqual([]); expect(s.errors).toEqual([]);
});
for (const staff of [false, true]) test(`${staff ? 'staff' : 'owner'} uncertain recovery supports keyboard, narrow reflow and doubled text`, async ({ page }) => {
    const s = await fixture(page, staff ? 'close' : 'request', staff); await draft(page, staff ? 'close' : 'request');
    await page.evaluate(() => { window.followState.lost = true; }); await button(page, staff ? 'Reply and close follow-up' : 'Send request').click();
    await expect(button(page, 'Retry captured action')).toBeEnabled(); await page.setViewportSize({ width: 320, height: 1100 });
    await page.locator('html').evaluate(e => e.style.setProperty('font-size', '200%', 'important'));
    expect((await new AxeBuilder({ page }).include(staff ? '#record-drawer' : 'main').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await panel(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
    await button(page, 'Retry captured action').scrollIntoViewIfNeeded(); await page.screenshot({ path: `/tmp/etsis-follow-up-${staff ? 'staff' : 'owner'}-recovery.png` });
    await button(page, 'Retry captured action').press('Enter'); await expect(panel(page)).toContainText('Follow-up saved.');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});

test('an unverified current packet clears private drafts instead of enabling another write', async ({ page }) => {
    const s = await fixture(page, 'close', true); await draft(page, 'close');
    await page.evaluate(() => { window.followState.malformed = true; }); await button(page, 'Refresh requests').click();
    await expect(panel(page).getByRole('alert')).toContainText('no longer available');
    await expect(panel(page).getByRole('textbox')).toHaveCount(0); await expect(panel(page)).not.toContainText('Fictional unverified private reply');
    expect(await calls(page, 'write')).toEqual([]); expect(s.errors).toEqual([]);
});
test('page exit removes pending follow-up content and prevents a retained control from writing again', async ({ page }) => {
    const s = await fixture(page); await draft(page, 'request');
    await page.evaluate(() => { window.followState.lost = true; }); await button(page, 'Send request').click();
    const retry = await button(page, 'Retry captured action').elementHandle();
    await page.evaluate(() => dispatchEvent(new Event('pagehide'))); await retry.evaluate(e => e.click());
    await expect(panel(page).getByRole('textbox')).toHaveCount(0); expect(await calls(page, 'write')).toHaveLength(1);
    expect(await page.evaluate(() => !!document.querySelector('[data-private-confirmation-pending]'))).toBe(false); expect(s.errors).toEqual([]);
});

for (const change of ['status', 'area']) test(`a refused new request preserves its wording without silently adopting a changed ${change}`, async ({ page }) => {
    const s = await fixture(page); await draft(page, 'request');
    await panel(page).getByLabel('What needs attention?', { exact: true }).selectOption('answers');
    await page.evaluate(change => { const s = window.followState; s.faults.write = 409;
        if (change === 'status') s.status = 'accepted'; else s.areas = ['program', 'entry_term', 'checklist', 'documents']; }, change);
    await button(page, 'Send request').click(); await expect(panel(page)).toContainText('Your draft is retained');
    await button(page, 'Refresh requests').click();
    if (change === 'status') {
        const area = panel(page).getByLabel('What needs attention?', { exact: true });
        await expect(area).toHaveValue('answers');
        await expect(panel(page).getByLabel('Describe the correction you would like', { exact: true }))
            .toHaveValue('Fictional retained follow-up wording.');
        await expect(button(page, 'Send request')).toBeDisabled();
        await area.selectOption('entry_term');
        await expect(button(page, 'Send request')).toBeEnabled();
    } else {
        await expect(panel(page).getByLabel('Unsent follow-up message')).toHaveValue('Fictional retained follow-up wording.');
        await expect(button(page, 'Send request')).toHaveCount(0);
        page.once('dialog', dialog => dialog.dismiss());
        await button(page, 'Discard unsent message').press('Enter');
        await expect(panel(page).getByLabel('Unsent follow-up message')).toHaveValue('Fictional retained follow-up wording.');
        page.once('dialog', dialog => dialog.accept());
        await button(page, 'Discard unsent message').press('Enter');
        await expect(panel(page).getByLabel('What needs attention?', { exact: true })).toBeFocused();
        await expect(panel(page).getByLabel('Describe the correction you would like')).toHaveValue('');
    }
    expect((await calls(page, 'write'))[0].body.area).toBe('answers');
    expect(await calls(page, 'write')).toHaveLength(1); expect(s.errors).toEqual([]);
});

for (const [key, value] of Object.entries({ application_id: 'other', channel: 'owner', finished: true, after: 'wrong' })) {
    test('staff discard a follow-up reply on a different ' + key, async ({ page }) => {
        const state = await fixture(page, 'close', true);
        await draft(page, 'close');
        await page.evaluate(([key, value]) => { window.followState.override = { [key]: value }; }, [key, value]);
        await button(page, 'Refresh requests').click();
        await expect(panel(page)).toContainText('no longer available');
        await expect(panel(page)).not.toContainText('Fictional original request.');
        await expect(panel(page).locator('textarea')).toHaveCount(0);
        expect(await calls(page, 'write')).toHaveLength(0);
        expect(state.errors).toEqual([]);
    });
}
