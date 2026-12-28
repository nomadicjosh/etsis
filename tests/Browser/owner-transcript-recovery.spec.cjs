const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id, student, feeId } = require('./support/owner-transcript-fixture.cjs');
const body = page => page.locator('#campus-service-content');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const email = page => body(page).getByLabel('Street address', { exact: true });
const street = '100 Fictional Private Way';
const recipient = JSON.stringify({ name: 'Fictional Records Reader', organization: '', line1: street, line2: '',
    city: 'Exampleton', region: '', postal_code: '', country: 'Fictionland' });
const count = (s, stage) => s.calls.filter(c => c.stage === stage).length;
const gate = () => { let release; const promise = new Promise(resolve => { release = resolve; }); return { promise, release }; };
async function draft(page) {
    await body(page).getByLabel('How should we deliver it?', { exact: true }).selectOption('mail');
    for (const [label, value] of [['Recipient name', 'Fictional Records Reader'], ['Street address', street],
        ['City or town', 'Exampleton'], ['Country', 'Fictionland']]) await body(page).getByLabel(label, { exact: true }).fill(value);
}
async function submitted(page) { const s = await fixture(page); await draft(page); await button(page, 'Request official transcript').click(); await expect(button(page, 'Cancel request')).toBeVisible(); return s; }
for (const paid of [false, true]) for (const lost of [false, true]) test(`${paid ? 'assessed' : 'free'} transcript request preserves its exact recipient and identifier through ${lost ? 'lost accepted reply' : 'required-current-read conflict'}`, async ({ page }) => {
    const s = await fixture(page, { paid, cleared: true }); await draft(page); if (lost) s.lostRequest = true; else s.faults.me = 409;
    await button(page, 'Request official transcript').click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(email(page)).toBeDisabled(); await expect(body(page).getByLabel('How should we deliver it?', { exact: true })).toBeDisabled(); await expect(button(page, 'Refresh transcript requests')).toBeDisabled();
    const path = page.url(); await page.locator('a[href="/portal/student/"]').first().dispatchEvent('click'); expect(page.url()).toBe(path);
    expect(await page.evaluate(() => { const e = new Event('beforeunload', { cancelable: true }); window.dispatchEvent(e); return e.defaultPrevented; })).toBe(true);
    const prepared = count(s, 'prepare'), original = s.calls.find(c => c.stage === 'request').data;
    s.faults = {}; await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0); await expect(button(page, 'Cancel request')).toBeVisible();
    const writes = s.calls.filter(c => c.stage === 'request'); expect(writes).toHaveLength(2); expect(writes[1].data).toEqual(original); expect(count(s, 'prepare')).toBe(prepared); expect(s.requests).toHaveLength(1);
    expect(original).toMatchObject({ delivery: 'mail', recipient, student_id: student, ...(paid ? { request_id: feeId } : {}) }); expect(s.errors).toEqual([]);
});
for (const accepted of [false, true]) test(`uncertain cancellation ${accepted ? 'already accepted' : 'not yet accepted'} checks actual status before another write`, async ({ page }) => {
    const s = await submitted(page); if (accepted) s.lostCancel = true; else s.faults.cancel = 503;
    await button(page, 'Cancel request').click(); await button(page, 'Confirm cancellation').click(); const check = button(page, 'Check cancellation status'); await expect(check).toBeEnabled(); await expect(button(page, 'Request official transcript')).toBeDisabled();
    s.faults = {}; await check.focus(); await page.keyboard.press('Enter'); await expect(check).toHaveCount(0); await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('cancelled');
    expect(count(s, 'cancel')).toBe(accepted ? 1 : 2); expect(s.requests[0].version).toBe(1); expect(s.errors).toEqual([]);
});
for (const code of [409, 503]) test(`an accepted cancellation with unavailable current read ${code} keeps status-only recovery`, async ({ page }) => {
    const s = await submitted(page); s.faults.me = code;
    await button(page, 'Cancel request').click(); await button(page, 'Confirm cancellation').click(); const check = button(page, 'Check cancellation status'); await expect(check).toBeEnabled(); await check.click(); await expect(check).toBeEnabled(); expect(count(s, 'cancel')).toBe(1);
    s.faults = {}; await check.click(); await expect(check).toHaveCount(0); await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('cancelled'); expect(count(s, 'cancel')).toBe(1); expect(s.errors).toEqual([]);
});
for (const status of ['ready', 'fulfilled', 'cancelled', 'pending']) test(`cancellation recovery shows a newer ${status} request without replaying the obsolete write`, async ({ page }) => {
    const s = await submitted(page); s.faults.cancel = 503; await button(page, 'Cancel request').click(); await button(page, 'Confirm cancellation').click(); const check = button(page, 'Check cancellation status'); await expect(check).toBeEnabled();
    s.requests[0].status = status; s.requests[0].version += status === 'fulfilled' ? 2 : 1; s.faults = {}; await check.click(); await expect(check).toHaveCount(0);
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText(status); expect(count(s, 'cancel')).toBe(1);
    if (status === 'pending') { await button(page, 'Cancel request').click(); await button(page, 'Confirm cancellation').click(); await expect(button(page, 'Cancel request')).toHaveCount(0); expect(s.calls.filter(c => c.stage === 'cancel').at(-1).data.version).toBe(1); }
    else await expect(button(page, 'Cancel request')).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('definitely refused submission retains delivery details through failed and successful explicit refresh before a new intent', async ({ page }) => {
    const s = await fixture(page); await draft(page); s.faults.request = 409;
    await button(page, 'Request official transcript').click(); await expect(button(page, 'Request official transcript')).toBeDisabled(); await expect(email(page)).toHaveValue(street);
    s.faults.me = 503; await button(page, 'Refresh transcript requests').click(); await expect(button(page, 'Refresh transcript requests')).toBeEnabled(); await expect(email(page)).toHaveValue(street); await expect(button(page, 'Request official transcript')).toBeDisabled();
    const old = s.calls.find(c => c.stage === 'request').data.request_id; s.faults = {}; await button(page, 'Refresh transcript requests').click(); await expect(email(page)).toHaveValue(street); await expect(body(page).getByLabel('How should we deliver it?', { exact: true })).toHaveValue('mail');
    await button(page, 'Request official transcript').click(); await expect(button(page, 'Cancel request')).toBeVisible(); expect(s.requests[0].id).not.toBe(old); expect(s.errors).toEqual([]);
});
for (const stage of ['prepare', 'request', 'me']) for (const code of [403, 404]) test(`${stage} denial ${code} removes private delivery fields and diagnostics`, async ({ page }) => {
    const s = await fixture(page); await draft(page); s.faults[stage] = code; await button(page, 'Request official transcript').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared'); await expect(body(page).getByRole('textbox')).toHaveCount(0); await expect(body(page)).not.toContainText('Fictional private request diagnostic'); expect(s.errors).toEqual([]);
});
for (const stage of ['prepare', 'request', 'me']) test(`${stage} sign-in expiry keeps normal login navigation and clears the recipient draft`, async ({ page }) => {
    const s = await fixture(page); await draft(page); s.faults[stage] = 401; await button(page, 'Request official transcript').click();
    await expect(page).toHaveURL(/\/login\/$/); await expect(email(page)).toHaveCount(0); expect(s.errors).toEqual([]);
});
for (const [index, alter] of [r => ({ ...r, person: { ...r.person, id: id(99) } }), r => ({ ...r, transcript_requests: r.transcript_requests.map(row => ({ ...row, student_id: id(99) })) }), r => ({ ...r, transcript_requests: [] }), r => ({ ...r, students: [] }), r => ({ ...r, request_id: null }), r => ({ ...r, students: [...r.students, null] })].entries()) test(`required owner context mismatch ${index} clears the original draft`, async ({ page }) => {
    const s = await fixture(page); await draft(page); s.alters.me = alter; await button(page, 'Request official transcript').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared'); await expect(email(page)).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('an inner fee-payment review keeps its checkout preview without preparing another request', async ({ page }) => {
    const s = await fixture(page, { paid: true }); await draft(page); await button(page, 'Request official transcript').click(); await expect(button(page, 'Review payment')).toBeVisible();
    const before = count(s, 'prepare'); await button(page, 'Review payment').click(); await expect(button(page, 'Pay securely')).toBeVisible(); expect(count(s, 'prepare')).toBe(before); expect(count(s, 'request')).toBe(0); expect(s.errors).toEqual([]);
});
test('changing delivery details and back invalidates an older fee-clearance reply before a fresh request', async ({ page }) => {
    const s = await fixture(page, { paid: true }); await draft(page); await button(page, 'Request official transcript').click(); await expect(button(page, 'Refresh payment status')).toBeVisible();
    const g = gate(); s.gates.fee = g.promise; s.cleared = true; await button(page, 'Refresh payment status').click(); await expect.poll(() => count(s, 'fee')).toBe(1);
    await email(page).fill('200 Changed Fictional Way'); await email(page).fill(street); await expect(button(page, 'Refresh payment status')).toHaveCount(0);
    const response = page.waitForResponse(r => r.url().endsWith(`/service-fees/${feeId}/`)); g.release(); await response; await page.waitForLoadState('networkidle'); expect(count(s, 'request')).toBe(0);
    await button(page, 'Request official transcript').click(); await expect(button(page, 'Cancel request')).toBeVisible(); expect(s.requests).toHaveLength(1); expect(s.requests[0].recipient).toBe(recipient); expect(s.errors).toEqual([]);
});
test('unknown fee-backed request removes the cleared fee gate and freezes the delivery draft after its enclosing task settles', async ({ page }) => {
    const s = await fixture(page, { paid: true }); await draft(page); await button(page, 'Request official transcript').click(); await expect(button(page, 'Refresh payment status')).toBeVisible();
    s.cleared = true; s.lostRequest = true; await button(page, 'Refresh payment status').click(); await expect(button(page, 'Retry original request')).toBeEnabled();
    await expect(button(page, 'Refresh payment status')).toHaveCount(0); await expect(email(page)).toBeDisabled(); await button(page, 'Retry original request').click(); await expect(button(page, 'Cancel request')).toBeVisible(); expect(s.errors).toEqual([]);
});
for (const stage of ['prepare', 'request', 'cancel']) test(`late ${stage} result cannot restore a replaced owner workspace or read current data`, async ({ page }) => {
    const s = stage === 'cancel' ? await submitted(page) : await fixture(page); if (stage !== 'cancel') await draft(page); const g = gate(); s.gates[stage] = g.promise;
    await button(page, stage === 'cancel' ? 'Cancel request' : 'Request official transcript').click();
    if (stage === 'cancel') await button(page, 'Confirm cancellation').click(); await expect.poll(() => count(s, stage)).toBeGreaterThan(0); const reads = count(s, 'me');
    await body(page).evaluate(e => e.replaceChildren(document.createElement('section'))); const response = page.waitForResponse(r => stage === 'prepare' ? r.url().endsWith('/service-fees/prepare/') : stage === 'cancel' ? r.url().endsWith('/status/') : r.url().endsWith('/transcripts/'));
    g.release(); await response; await page.waitForLoadState('networkidle'); expect(count(s, 'me')).toBe(reads); await expect(body(page).getByRole('textbox')).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('owner request recovery is keyboard accessible at 320 pixels with twice the text size', async ({ page }) => {
    const s = await fixture(page); await draft(page); s.lostRequest = true; await button(page, 'Request official transcript').click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
    await page.setViewportSize({ width: 320, height: 1100 }); const size = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize)); await page.locator('html').evaluate(e => e.style.setProperty('font-size', '200%', 'important'));
    await expect.poll(() => retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
    expect((await new AxeBuilder({ page }).include('#campus-main').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true); await retry.scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-owner-transcript-recovery.png' });
    await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});

for (const outcome of ['missing', 'wrong student', 'denied', 'late']) test('owner transcript receipt is ' + outcome, async ({ page }) => {
    const s = await fixture(page, { lostRequest: true });
    await draft(page);
    await button(page, 'Request official transcript').click();
    const check = button(page, 'Check saved transcript request');
    await expect(check).toBeEnabled();
    const original = s.calls.find(call => call.stage === 'request').data;
    const g = gate();
    await page.route('**/portal/api/transcripts/receipt/', async route => {
        expect(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'))).toEqual(original);
        await g.promise;
        if (outcome === 'denied') return route.fulfill({ status: 403, json: { error: 'Fictional private diagnostic' } });
        await route.fulfill({ json: { receipt: outcome === 'missing' ? null : {
            request_id: original.request_id, delivery: original.delivery,
            student_id: outcome === 'wrong student' ? id(99) : student,
        } } });
    });
    const path = page.url();
    const response = page.waitForResponse(r => r.url().endsWith('/transcripts/receipt/'));
    await check.press('Enter');
    await expect(button(page, 'Retry original request')).toBeDisabled();
    if (outcome === 'late') await body(page).evaluate(e => e.replaceChildren(document.createElement('section')));
    g.release();
    await response;
    if (outcome === 'missing') {
        await expect(check).toBeEnabled();
        await expect(email(page)).toBeDisabled();
        await expect(button(page, 'Retry original request')).toBeEnabled();
    } else if (outcome === 'late') {
        await page.waitForLoadState('networkidle');
        await expect(body(page).getByRole('textbox')).toHaveCount(0);
    } else {
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page)).not.toContainText('Fictional private diagnostic');
        await expect(email(page)).toHaveCount(0);
    }
    expect(page.url()).toBe(path);
    expect(count(s, 'request')).toBe(1);
    expect(s.errors).toEqual([]);
});

for (const outcome of ['retry', 'denied', 'foreign', 'foreign student', 'repeated cursor', 'late']) test('older transcript requests handle ' + outcome, async ({ page }) => {
    const item = n => ({ id: id(n), student_id: student, status: 'pending', requested_at: '2026-08-10T17:00:00Z',
        delivery: 'pickup', version: 0 });
    const recent = Array.from({ length: 50 }, (_, index) => item(100 - index));
    const s = await fixture(page, { requests: recent, alters: { me: result => ({ ...result, transcript_next_after: id(51) }) } });
    await draft(page);
    const cursors = [];
    const g = gate();
    await page.route('**/portal/api/transcripts/**', async route => {
        const after = new URL(route.request().url()).searchParams.get('after');
        cursors.push(after);
        if (outcome === 'late') await g.promise;
        if (outcome === 'denied' || (outcome === 'retry' && cursors.length === 1)) {
            return route.fulfill({ status: outcome === 'denied' ? 403 : 503, json: { error: 'Private diagnosis' } });
        }
        return route.fulfill({ json: { person_id: outcome === 'foreign' ? id(99) : id(1), after,
            items: after ? [{ ...item(outcome === 'repeated cursor' ? 51 : 50),
                ...(outcome === 'foreign student' ? { student_id: id(99) } : {}) }] : recent, next_after: after ? null : id(51) } });
    });
    const old = button(page, 'Older transcript requests');
    await old.press('Enter');
    const table = page.getByRole('table', { name: 'Your transcript requests' });
    if (outcome === 'retry') {
        await expect(body(page).getByRole('alert').filter({ hasText: 'This page could not be loaded' })).toBeFocused();
        await expect(table).toContainText(id(51));
        await button(page, 'Retry loading transcript requests').press('Enter');
        await expect(table).toContainText(id(50));
        await expect(table).not.toContainText(id(51));
        await expect(button(page, 'Cancel request')).toHaveCount(0);
        await button(page, 'Newer transcript requests').press('Enter');
        await expect(table).toContainText(id(51));
        await expect(old).toBeEnabled();
        await expect(email(page)).toHaveValue(street);
        expect(cursors).toEqual([id(51), id(51), null]);
    } else if (outcome === 'late') {
        await expect.poll(() => cursors.length).toBe(1);
        const response = page.waitForResponse(r => r.url().includes('/transcripts/?after='));
        await body(page).evaluate(e => e.replaceChildren(document.createElement('section')));
        g.release();
        await response;
        await expect(table).toHaveCount(0);
    } else {
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(email(page)).toHaveCount(0);
        await expect(table).toHaveCount(0);
    }
    await expect(body(page)).not.toContainText('Private diagnosis');
    expect(count(s, 'request') + count(s, 'cancel') + count(s, 'prepare')).toBe(0);
    expect(s.errors).toEqual([]);
});

for (const fault of ['different fee', 'different student', 'application', 'already applied', 'changed to free', 'denied']) {
    test('transcript fee refresh clears delivery details on ' + fault, async ({ page }) => {
        const state = await fixture(page, { paid: true });
        await draft(page);
        await button(page, 'Request official transcript').click();
        const refresh = button(page, 'Refresh payment status');
        await expect(refresh).toBeVisible();
        state.cleared = true;
        if (fault === 'denied') state.faults.fee = 403;
        state.alters.fee = data => {
            if (fault === 'different fee') data.fee_id = id(91);
            if (fault === 'different student') data.target.student_id = id(92);
            if (fault === 'application') data.purpose = 'application';
            if (fault === 'already applied') data.applied_to = id(93);
            if (fault === 'changed to free') return { required: false, cleared: true, fee_id: null };
            return data;
        };
        await refresh.press('Enter');
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(email(page)).toHaveCount(0);
        await expect(button(page, 'Review payment')).toHaveCount(0);
        expect(count(state, 'request')).toBe(0);
        expect(count(state, 'prepare')).toBe(1);
        expect(state.errors).toEqual([]);
    });
}

for (const outcome of ['confirmed', 'wrong student', 'unavailable']) {
    test('off-page transcript submission checks its original receipt when ' + outcome, async ({ page }) => {
        const state = await fixture(page, { paid: true, cleared: true });
        await draft(page);
        state.alters.me = result => {
            result.transcript_requests = Array.from({ length: 50 }, (_, index) => ({
                id: id(1000 - index), student_id: student, requested_at: '2026-08-10T17:00:00Z', version: 0,
                delivery: 'pickup', status: 'pending',
            }));
            result.transcript_next_after = id(951);
            return result;
        };
        let checks = 0;
        await page.route('**/portal/api/transcripts/receipt/', route => {
            checks++;
            const original = state.calls.find(call => call.stage === 'request').data;
            expect(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'))).toEqual(original);
            return route.fulfill({ json: { receipt: outcome === 'unavailable' ? null : {
                request_id: feeId, student_id: outcome === 'wrong student' ? id(90) : student, delivery: 'mail',
            } } });
        });
        await button(page, 'Request official transcript').press('Enter');
        if (outcome === 'confirmed') await expect(page).toHaveURL(new RegExp('/transcripts/requests/' + feeId + '/$'));
        if (outcome === 'wrong student') await expect(body(page)).toContainText('Private workflow details have been cleared');
        if (outcome === 'unavailable') await expect(button(page, 'Check saved transcript request')).toBeEnabled();
        expect(count(state, 'request')).toBe(1);
        expect(count(state, 'prepare')).toBe(1);
        expect(checks).toBe(1);
        expect(state.errors).toEqual([]);
    });
}

test('initial transcript history rejects another student before opening the delivery form', async ({ page }) => {
    await fixture(page);
    await page.route('**/portal/api/transcript-context/', route => route.fulfill({ json: {
        person: { id: id(1), given_name: 'Fictional', family_name: 'Student' },
        students: [{ id: student }], applications: [], contact: {}, restrictions: [], accounts: [], news: [],
        request_id: id(200), transcript_requests: [{ id: id(99), student_id: id(98), delivery: 'pickup',
            requested_at: '2026-08-10T17:00:00Z', version: 0, status: 'pending' }],
    } }));
    await page.reload();
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText(id(99));
    await expect(button(page, 'Request official transcript')).toHaveCount(0);
});

test('denied transcript controls retire even when a delayed event targets the detached form', async ({ page }) => {
    const state = await fixture(page);
    await draft(page);
    const field = await email(page).elementHandle();
    state.faults.me = 403;
    await button(page, 'Refresh transcript requests').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    expect(await field.evaluate(input => input.value)).toBe('');
    await field.evaluate(input => {
        input.value = '300 Another Fictional Way';
        input.form.dispatchEvent(new Event('submit', { cancelable: true }));
    });
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(resolve)));
    expect(count(state, 'prepare')).toBe(0);
    expect(count(state, 'request')).toBe(0);
    expect(state.errors).toEqual([]);
});

for (const [problem, delta] of [
    ['changed request time', { requested_at: '2026-08-11T17:00:00Z' }],
    ['impossible date', { requested_at: '2026-02-30T10:00:00-07:00' }],
    ['changed status at the same version', { status: 'cancelled' }],
    ['delivery without a preparation revision', { status: 'fulfilled', version: 2 }],
    ['older revision', { version: 0 }],
]) test('cancellation recovery clears a ' + problem + ' without another write', async ({ page }) => {
    const s = await submitted(page);
    s.requests[0].version = 1;
    await button(page, 'Refresh transcript requests').press('Enter');
    await expect(button(page, 'Cancel request')).toBeEnabled();
    s.faults.cancel = 503;
    await button(page, 'Cancel request').click();
    await button(page, 'Confirm cancellation').click();
    const check = button(page, 'Check cancellation status');
    await expect(check).toBeEnabled();
    Object.assign(s.requests[0], delta);
    s.faults = {};
    await check.press('Enter');
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(button(page, 'Cancel request')).toHaveCount(0);
    expect(count(s, 'cancel')).toBe(1);
    expect(s.errors).toEqual([]);
});
