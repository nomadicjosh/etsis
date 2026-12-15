'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, open, review, id } = require('./support/grade-certification-fixture.cjs');
const click = (page, name) => page.getByRole('button', { name, exact: true }).click();
const body = page => page.locator('#drawer-body');
async function prepared(page, records = 0) {
    const state = await fixture(page); for (let n = 0; n < records; n++) state.record();
    await open(page); await page.getByLabel('Certification reason', { exact: true }).fill('  Fictional private certification rationale.  ');
    await page.getByRole('checkbox').check(); return state;
}
async function draft(page) {
    await expect(page.getByLabel('Certification reason', { exact: true })).toHaveValue('  Fictional private certification rationale.  ');
    await expect(page.getByRole('checkbox')).toBeChecked();
}
async function compare(page) { await click(page, 'Review certification'); await expect(page.getByRole('button', { name: 'Confirm certification', exact: true })).toBeEnabled(); }
async function cleared(page) {
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page).locator('input,textarea,table')).toHaveCount(0);
    expect(await body(page).innerText()).not.toMatch(/Alex Example|Fictional private|FIC-100/);
}

test('initial readiness retries its exact private read without certifying or exposing upstream text', async ({ page }) => {
    const state = await fixture(page); state.faults.readiness = 503; await open(page);
    await expect(body(page).getByRole('alert')).toBeFocused(); await click(page, 'Retry certification read');
    await expect(page.getByLabel('Certification reason', { exact: true })).toBeVisible();
    const calls = state.requests.filter(call => call.stage === 'readiness'); expect(calls).toHaveLength(2); expect(calls[1].url).toBe(calls[0].url);
    expect(state.receipts.size).toBe(0); expect(await body(page).innerText()).not.toContain('upstream'); expect(state.errors).toEqual([]);
});

test('failed current readiness keeps the raw reason and acknowledgement for the same read', async ({ page }) => {
    const state = await prepared(page); state.faults.readiness = 503;
    await click(page, 'Refresh readiness'); await click(page, 'Retry certification read'); await draft(page);
    expect(state.receipts.size).toBe(0); expect(state.errors).toEqual([]);
});

test('a failed comparison retries the same raw reason and acknowledgement before any decision', async ({ page }) => {
    const state = await prepared(page); state.faults.review = 503;
    await click(page, 'Review certification'); await click(page, 'Retry certification review');
    await expect(page.getByRole('button', { name: 'Confirm certification', exact: true })).toBeEnabled();
    const calls = state.requests.filter(call => call.stage === 'review'); expect(calls).toHaveLength(2); expect(calls[1].data).toEqual(calls[0].data);
    await click(page, 'Revise certification'); await draft(page); expect(state.receipts.size).toBe(0); expect(state.errors).toEqual([]);
});

test('history cursor and retained-roster failures retry independently and restore the draft and selected focus', async ({ page }) => {
    const state = await prepared(page, 12); await click(page, 'Certification history'); state.faults.history = 503;
    await click(page, 'Next page'); await click(page, 'Retry certification read');
    const history = state.requests.filter(call => call.stage === 'history'); expect(history.at(-1).url).toBe(history.at(-2).url);
    state.faults.detail = 503; await page.getByRole('button', { name: 'Open retained roster', exact: true }).first().click();
    await click(page, 'Retry certification read');
    const detail = state.requests.filter(call => call.stage === 'detail'); expect(detail[1].url).toBe(detail[0].url);
    await click(page, 'Back to certification history'); await expect(page.getByRole('button', { name: 'Open retained roster', exact: true }).first()).toBeFocused();
    await click(page, 'Back to readiness'); await draft(page); await click(page, 'Certification history');
    expect(state.requests.filter(call => call.stage === 'history').at(-1).url).toContain('before=3');
    await click(page, 'Previous page'); await expect(page.getByRole('button', { name: 'Open retained roster', exact: true })).toHaveCount(10); expect(state.errors).toEqual([]);
});

test('lost certification locks the original proof and preserves later observations through exact retry and an independent current-read failure', async ({ page }) => {
    const state = await prepared(page); await compare(page); state.lost = true; await click(page, 'Confirm certification');
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    await expect(page.getByRole('button', { name: 'Revise certification', exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Retry certification review', exact: true })).toBeDisabled();
    const original = state.requests.find(call => call.stage === 'confirm').data;
    state.rows[0].grade_code = 'B'; state.rows[0].attempted_milli = 1500; state.rows[0].completed_milli = 1500; state.record();
    const later = structuredClone(state.records); await page.keyboard.press('Escape'); await click(page, 'Close record'); await expect(retry).toBeVisible();
    await page.locator('.workspace-nav-link[data-workspace="courses"]').evaluate(el => el.click()); await expect(retry).toBeVisible();
    await retry.press('Enter'); await expect(body(page)).toContainText('Certification 1 confirms the original instruction');
    const writes = state.requests.filter(call => call.stage === 'confirm'); expect(writes).toHaveLength(2); expect(writes[1].data).toEqual(original);
    expect(state.records).toEqual(later); expect(state.receipts.size).toBe(1);
    state.faults.readiness = 503; await click(page, 'Refresh readiness'); await click(page, 'Show original certification receipt');
    await expect(body(page)).toContainText('Certification 1 confirms the original instruction');
    await click(page, 'Refresh readiness'); await expect(body(page)).toContainText('1.500'); await expect(page.getByLabel('Certification reason', { exact: true })).toHaveValue('');
    expect(state.records).toEqual(later); expect(state.errors).toEqual([]);
});

test('a definite refusal retains the draft for a fresh source and new reviewed operation', async ({ page }) => {
    const state = await prepared(page); await compare(page); state.faults.confirm = 409;
    await click(page, 'Confirm certification'); await expect(page.getByRole('button', { name: 'Confirm certification', exact: true })).toBeDisabled();
    await click(page, 'Revise certification'); await draft(page); await compare(page); await click(page, 'Confirm certification');
    await expect(body(page)).toContainText('Class grade certification recorded.');
    const writes = state.requests.filter(call => call.stage === 'confirm'); expect(writes).toHaveLength(2); expect(writes[1].data.operation_id).not.toBe(writes[0].data.operation_id);
    expect(state.records).toHaveLength(1); expect(state.errors).toEqual([]);
});

for (const stage of ['readiness', 'review', 'confirm', 'history', 'detail']) test(`${stage} denial clears reasons, acknowledgements and private roster context`, async ({ page }) => {
    let state;
    if (stage === 'readiness') { state = await fixture(page); state.faults.readiness = 403; await open(page); }
    else {
        state = await prepared(page, stage === 'history' || stage === 'detail' ? 1 : 0);
        if (stage === 'confirm') await compare(page);
        if (stage === 'detail') await click(page, 'Certification history');
        state.faults[stage] = 403;
        if (stage === 'detail') await click(page, 'Open retained roster');
        else await click(page, { review: 'Review certification', confirm: 'Confirm certification', history: 'Certification history' }[stage]);
    }
    await cleared(page); expect(state.receipts.size).toBe(0); expect(state.errors).toEqual([]);
});

const damage = [
    ['readiness', 'section', data => { data.section.id = id(999); }],
    ['readiness', 'source version', data => { data.expected_version = -1; }],
    ['readiness', 'duplicate student', data => { data.rows.push(data.rows[0]); }],
    ['readiness', 'partial roster', data => { data.rows = Array.from({ length: 51 }, (_, n) => ({ ...data.rows[0], student_id: id(n + 100) })); }],
    ['readiness', 'unknown gap state', data => { data.history_gaps = null; }],
    ['review', 'reason', data => { data.reason = 'Fictional borrowed instruction'; }],
    ['review', 'acknowledgement', data => { data.acknowledged_history_gaps = false; }],
    ['review', 'proof', data => { data.review_token = ''; }],
    ['confirm', 'operation identity', data => { data.operation_id = id(999); }],
    ['confirm', 'accepted version', data => { data.version++; }],
    ['history', 'cursor cycle', data => { data.next_before = 1; }],
    ['history', 'borrowed duplicate identity', data => { data.items.push({ ...data.items[0], version: 2 }); }],
    ['detail', 'section', data => { data.section.id = id(999); }],
    ['detail', 'operation identity', data => { data.operation_id = id(999); }],
    ['detail', 'student count', data => { data.student_count++; }],
];
for (const [stage, label, change] of damage) test(`${stage} mismatched ${label} cannot advance a certification task`, async ({ page }) => {
    let state;
    if (stage === 'readiness') { state = await fixture(page); state.damage = { stage, change }; await open(page); }
    else {
        state = await prepared(page, ['history', 'detail'].includes(stage) ? 1 : 0);
        if (stage === 'confirm') await compare(page);
        if (stage === 'detail') await click(page, 'Certification history');
        state.damage = { stage, change };
        await click(page, { review: 'Review certification', confirm: 'Confirm certification', history: 'Certification history', detail: 'Open retained roster' }[stage]);
    }
    await cleared(page); expect(state.errors).toEqual([]);
});

for (const status of [200, 403]) test(`retired comparison ${status} cannot replace a newer readiness draft`, async ({ page }) => {
    const state = await prepared(page); state.pause('review'); if (status !== 200) state.faults.review = status;
    await click(page, 'Review certification'); await expect.poll(() => state.requests.filter(call => call.stage === 'review').length).toBe(1);
    await click(page, 'Revise certification'); await page.getByLabel('Certification reason', { exact: true }).fill('Fictional newer private rationale.');
    state.release.review(); delete state.gates.review;
    await expect(page.getByLabel('Certification reason', { exact: true })).toHaveValue('Fictional newer private rationale.');
    await compare(page); await expect(body(page)).toContainText('Fictional newer private rationale.'); expect(state.errors).toEqual([]);
});

test('obsolete reattached controls and a late retained roster cannot restore an earlier task', async ({ page }) => {
    const state = await prepared(page, 1);
    await page.getByRole('button', { name: 'Review certification', exact: true }).evaluate(el => { window.retiredCertificationControl = el; });
    await click(page, 'Certification history'); state.pause('detail'); await click(page, 'Open retained roster');
    await expect.poll(() => state.requests.filter(call => call.stage === 'detail').length).toBe(1);
    await click(page, 'Back to certification history'); await click(page, 'Back to readiness'); await draft(page);
    const count = state.requests.length;
    await page.evaluate(() => { document.querySelector('#drawer-body').append(window.retiredCertificationControl); window.retiredCertificationControl.click(); window.retiredCertificationControl.remove(); });
    expect(state.requests).toHaveLength(count); state.release.detail(); await draft(page);
    await click(page, 'Close record'); await expect(page.locator('#record-drawer')).not.toBeVisible(); await open(page);
    await expect(page.getByLabel('Certification reason', { exact: true })).toHaveValue(''); expect(state.errors).toEqual([]);
});

test('fifty deliberate history pages stop without an unbounded continuation', async ({ page }) => {
    const state = await prepared(page); state.many = true; await click(page, 'Certification history');
    for (let n = 0; n < 50; n++) await click(page, 'Next page');
    await expect(body(page)).toContainText('page limit was reached'); await expect(body(page).getByRole('alert')).toBeInViewport();
    expect(state.requests.filter(call => call.stage === 'history')).toHaveLength(50); expect(state.errors).toEqual([]);
});

test('empty classes and absent versus zero credit quantities stay explicit without invented readiness', async ({ page }) => {
    const state = await fixture(page); state.rows = []; state.ready = false; await open(page);
    await expect(page.getByRole('button', { name: 'Review certification', exact: true })).toBeDisabled(); await expect(body(page)).toContainText('An empty class cannot be certified');
    state.rows = [{ student_id: id(2), current_name: 'Alex Example', current_institutional_id: null, course_code: 'FICT', course_title: 'Fictional zero', status: 'W', grade_code: 'W', attempted_milli: 0, completed_milli: 0 }]; state.ready = true;
    await click(page, 'Refresh readiness'); await expect(body(page)).toContainText('0.000'); await expect(body(page)).toContainText('Not recorded');
    state.rows[0].attempted_milli = null; await click(page, 'Refresh readiness'); await expect(body(page).getByRole('cell', { name: 'Not recorded', exact: true })).toHaveCount(2);
    expect(state.records).toHaveLength(0); expect(state.errors).toEqual([]);
});

test('enlarged certification retry has visible focus, narrow reflow and keyboard access', async ({ page }) => {
    const state = await prepared(page); await page.setViewportSize({ width: 320, height: 1000 }); await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await compare(page); state.lost = true; await click(page, 'Confirm certification');
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    await retry.focus();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await body(page).evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true);
    await page.screenshot({ path: '/tmp/etsis-certification-retry-phone.png' }); await retry.press('Enter');
    await expect(body(page).locator('h3').first()).toBeFocused(); state.faults.readiness = 503; await click(page, 'Refresh readiness');
    await expect(body(page).getByRole('alert')).toBeFocused(); await click(page, 'Retry certification read'); await draftAfterAcceptance(page);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(state.errors).toEqual([]);
});
async function draftAfterAcceptance(page) { await expect(page.getByLabel('Certification reason', { exact: true })).toHaveValue(''); }

test('an explicitly empty reason and unchecked acknowledgement survive history and readiness refresh', async ({ page }) => {
    const state = await prepared(page, 1);
    await page.getByLabel('Certification reason', { exact: true }).fill(''); await page.getByRole('checkbox').uncheck();
    await click(page, 'Certification history'); await click(page, 'Back to readiness');
    await expect(page.getByLabel('Certification reason', { exact: true })).toHaveValue(''); await expect(page.getByRole('checkbox')).not.toBeChecked();
    await click(page, 'Review certification'); expect(state.requests.filter(call => call.stage === 'review')).toHaveLength(0);
    expect(state.errors).toEqual([]);
});


test('saved certification lookup preserves the draft and exposes metadata only at narrow width', async ({ page }) => {
    const state = await prepared(page, 1), original = state.records[0];
    await body(page).getByRole('button', {name:'Find saved certification',exact:true}).press('Enter');
    const reference = body(page).getByRole('textbox',{name:'Class certification reference',exact:true});
    await expect(reference).toBeFocused();
    await reference.fill(id(999));await reference.press('Enter');
    await expect(body(page).getByRole('alert')).toContainText('Could not read a saved certification');
    await reference.fill(original.operation_id);await reference.press('Enter');
    await expect(body(page).getByRole('heading',{name:'Class grade certification recorded.',exact:true})).toBeFocused();
    await expect(body(page)).not.toContainText('Alex Example');
    await expect(body(page)).not.toContainText(original.reason);
    await page.setViewportSize({width:320,height:900});await page.addStyleTag({content:'html {font-size:200%}'});
    expect(await body(page).evaluate(element => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
    const scan = await new AxeBuilder({page}).include('#record-drawer').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    await body(page).getByRole('button',{name:'Refresh readiness',exact:true}).click();
    await draft(page);
    expect(state.calls.filter(item => item.stage === 'confirm')).toHaveLength(0);
});

test('certification privacy follows just the selected row and preserves the class draft', async ({ page }) => {
    const state = await fixture(page);
    state.rows.push({ ...state.rows[0], student_id: id(3), current_name: 'Jamie Example', current_institutional_id: 'FIC-101' });
    let release;
    const pending = new Promise(resolve => { release = resolve; });
    const reads = [];
    await page.route('**/students/*/directory-privacy/', async route => {
        const student = new URL(route.request().url()).pathname.split('/')[3];
        reads.push(student);
        if (student === id(2)) await pending;
        if (reads.length === 3) return route.fulfill({ status: 403, json: { error: 'Private directory diagnostic' } });
        return route.fulfill({ json: {
            student_id: student, name: student === id(2) ? 'Alex current' : 'Jamie current',
            institutional_id: 'FIC-100', directory_sharing_restricted: true,
            status: 'restricted', as_of: '2026-12-14', timezone: 'UTC',
        } });
    });
    await open(page);
    const reason = page.getByLabel('Certification reason', { exact: true });
    await reason.fill('Fictional unsaved class review');
    await page.getByRole('checkbox').check();
    expect(reads).toEqual([]);
    const lookup = name => body(page).getByRole('button', { name: 'Check directory privacy for ' + name, exact: true });
    await lookup('Alex Example').press('Enter');
    await expect.poll(() => reads.length).toBe(1);
    await lookup('Jamie Example').press('Enter');
    const notice = body(page).getByRole('region', { name: 'Student directory privacy', exact: true });
    await expect(notice).toContainText('Jamie current');
    const finished = page.waitForEvent('requestfinished', request => request.url().endsWith(id(2) + '/directory-privacy/'));
    release();
    await finished;
    await expect(notice).toContainText('Jamie current');
    await expect(lookup('Alex Example')).toHaveAttribute('aria-expanded', 'false');
    await notice.getByRole('button', { name: 'Refresh privacy status' }).press('Enter');
    await expect(notice).toContainText('no longer available');
    await expect(notice).not.toContainText(/Jamie current|Alex current|Private directory diagnostic/);
    await body(page).getByRole('button', { name: 'Close privacy notice' }).press('Enter');
    await expect(lookup('Jamie Example')).toBeFocused();
    await expect(reason).toHaveValue('Fictional unsaved class review');
    await expect(page.getByRole('checkbox')).toBeChecked();
    expect(reads).toEqual([id(2), id(3), id(3)]);
    expect(state.errors).toEqual([]);
});
