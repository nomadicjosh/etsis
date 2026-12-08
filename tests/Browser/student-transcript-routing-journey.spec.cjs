const { test, expect } = require('@playwright/test');
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' }, colleague = { 'X-Fictional-Transcript-Colleague': '1' };
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
test.use({ timezoneId: 'UTC' });
async function json(page, path, data, headers = {}, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store'); expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function setup(page) {
    const ids = await start(page, '?transcript_routing=1'); await register(page);
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await office.goto('/admin/');
    const graded = `/sis/sections/${ids.section}/`, before = await facts(page);
    const grades = await json(office, graded + `students/${ids.student}/grade-choices/`, {}, staff);
    const r = await json(office, graded + 'final-grades/review/', { student_id: ids.student, enrollment_id: before.enrollment_id,
        grade_id: grades.items.find(item => item.code === 'P').id, version: 0, reason: 'Fictional verified original transcript grade.' }, staff);
    await json(office, graded + 'final-grades/commit/', { student_id: ids.student, review_token: r.review_token }, staff);
    await page.goto('/portal/student/transcripts/'); await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('pending');
    const request = (await json(page, '/portal/api/me/')).transcript_requests[0].id;
    const other = await page.context().newPage(); await other.setExtraHTTPHeaders(colleague); await other.goto('/admin/');
    return { ids, office, other, request, base: `/sis/transcript-requests/${request}/`, before: await facts(page) };
}
async function open(s, p = s.office) {
    await p.goto('/admin/workspace/transcripts/'); await p.getByRole('button', { name: `Open Record ${s.request.slice(-6)}`, exact: true }).click();
    await expect(body(p).getByRole('heading', { name: 'Work assignment', exact: true })).toBeVisible();
    await expect(button(p, 'Save assignment')).toBeVisible();
}
async function choose(s) {
    await body(s.office).getByLabel('Search eligible colleagues', { exact: true }).fill('Routing'); await button(s.office, 'Search colleagues').click();
    await button(s.office, /^Fictional Routing Colleague/).click();
}
async function lostSave(s) {
    const p = s.office; let command;
    await p.route('**' + s.base + 'assignment/', async route => {
        if (route.request().method() !== 'POST') return route.continue();
        command = payload(route.request()); const response = await route.fetch(); expect(response.status()).toBe(200); return route.abort('failed');
    });
    await button(p, 'Save assignment').click(); await expect(body(p)).toContainText('The save result is uncertain'); await expect(button(p, 'Save assignment')).toBeDisabled();
    await expect(body(p).getByLabel('Search eligible colleagues', { exact: true })).toBeDisabled(); await p.unroute('**' + s.base + 'assignment/');
    let fail = true; await p.route('**' + s.base + 'assignment/', route => { if (fail) { fail = false; return route.abort('failed'); } return route.continue(); });
    await button(p, 'Reload assignment').click(); await expect(button(p, 'Reload assignment')).toBeEnabled(); await expect(button(p, 'Save assignment')).toBeDisabled();
    await p.unroute('**' + s.base + 'assignment/'); await button(p, 'Reload assignment').focus(); await p.keyboard.press('Enter'); await expect(button(p, 'Save assignment')).toBeEnabled(); return command;
}
async function original(s) {
    const current = await json(s.other, s.base + 'fulfillment/', undefined, colleague), path = s.base + `documents/${current.document.id}/`;
    const pdf = await post(s.other, path + 'pdf/', {}, colleague); expect(pdf.status()).toBe(200); const bytes = await pdf.body(); expect(bytes.subarray(0, 5).toString()).toBe('%PDF-');
    const html = await s.other.request.get(path + 'view/', { headers: colleague }); expect(html.status()).toBe(200); return { path, pdf: bytes, html: await html.body() };
}
test('owner request moves through recovered claims and delegation to independently prepared and delivered originals while routing never changes academic or financial facts', async ({ page }) => {
    test.setTimeout(150000); const s = await setup(page); expect(s.before).toMatchObject({ persons: 3, students: 1, credits: 1, balance_minor: 10001 });
    await open(s); await button(s.office, 'Assign to me').click(); const claim = await lostSave(s);
    await expect(body(s.office)).toContainText('You'); const assigned = await json(s.office, s.base + 'assignment/', undefined, staff);
    await button(s.office, 'Save assignment').click(); await expect(body(s.office)).toContainText('Transcript assignment saved.');
    expect((await json(s.office, s.base + 'assignment/', undefined, staff)).version).toBe(assigned.version);
    await choose(s); const delegated = await lostSave(s); const routed = await json(s.office, s.base + 'assignment/', undefined, staff);
    expect(routed).toMatchObject({ assignee_id: s.ids.transcript_colleague, assignee_person_id: s.ids.transcript_colleague_person }); expect(await facts(page)).toEqual(s.before);
    await json(s.office, s.base + 'assignment/', claim, staff, 409); await json(s.office, s.base + 'assignment/', delegated, staff, 409);
    await s.other.goto('/admin/workspace/transcripts/'); await s.other.getByLabel('Assigned work', { exact: true }).selectOption('mine');
    await expect(s.other.locator('#directory-results')).toContainText('Fictional Routing Colleague');
    await s.other.getByRole('button', { name: `Open Record ${s.request.slice(-6)}`, exact: true }).click(); await button(s.other, 'Review preparation').click();
    await body(s.other).getByLabel('I reviewed the academic record and institutional release requirements', { exact: true }).check(); await button(s.other, 'Prepare transcript').click();
    await expect(s.other.locator('#drawer-title')).toHaveText('Prepared transcript'); const packet = await original(s);
    expect(packet.html.toString()).toContain('Fictional Browser Student');
    await open(s); await button(s.office, 'Clear assignment').click();
    await button(s.other, 'Record delivery').click(); await body(s.other).getByLabel('Actual delivery time').fill('2026-08-10T17:00');
    await body(s.other).getByLabel('Delivery evidence / institutional reference').fill('Fictional independently verified pickup.');
    await button(s.other, 'Review delivery').click(); await button(s.other, 'Confirm delivery').click();
    await button(s.office, 'Save assignment').click(); await expect(body(s.office)).toContainText('The request or assignment changed');
    await button(s.office, 'Reload assignment').click(); await expect(body(s.office)).toContainText('Finished requests retain their assignment'); await expect(button(s.office, 'Save assignment')).toHaveCount(0);
    const finished = await json(s.office, s.base + 'assignment/', undefined, staff); expect(finished.assignee_id).toBe(routed.assignee_id); expect(finished.version).toBe(routed.version);
    expect(await (await s.other.request.get(packet.path + 'view/', { headers: colleague })).body()).toEqual(packet.html);
    expect(await (await post(s.other, packet.path + 'pdf/', {}, colleague)).body()).toEqual(packet.pdf);
    await page.goto('/portal/student/transcripts/'); await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('fulfilled');
    expect((await facts(page)).financial_digest).toBe(s.before.financial_digest); expect((await facts(page)).credit_id).toBe(s.before.credit_id);
    expect((await page.request.get(s.base + 'assignment/')).status()).toBe(403);
    expect((await post(s.office, s.base + 'assignment/', { ...claim, version: finished.version, request_version: finished.request_version }, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
test('unavailable colleagues, competing assignments and lost operator duty require fresh routing before a cancelled request retains its final assignment', async ({ page }) => {
    test.setTimeout(150000); const s = await setup(page), p = s.office; await open(s); await choose(s);
    await page.request.post('/fixture/transcript-routing-authority/?candidate=1&read=1'); await button(p, 'Save assignment').click(); await expect(button(p, 'Save assignment')).toBeDisabled();
    expect((await json(p, s.base + 'assignment/', undefined, staff)).version).toBe(0); await button(p, 'Reload assignment').click(); await expect(button(p, 'Save assignment')).toBeEnabled();
    await body(p).getByLabel('Search eligible colleagues', { exact: true }).fill('Routing'); await button(p, 'Search colleagues').click(); await expect(body(p)).toContainText('No eligible colleagues match');
    await button(p, 'Assign to me').click(); await button(p, 'Save assignment').click(); await expect(body(p)).toContainText('Transcript assignment saved.');
    await page.request.post('/fixture/transcript-routing-authority/?candidate=1&read=1&restore=1'); await button(p, 'Clear assignment').click();
    const current = await json(s.other, s.base + 'assignment/', undefined, colleague);
    await json(s.other, s.base + 'assignment/', { version: current.version, request_version: current.request_version, assignee_id: current.actor_id, assignee_person_id: current.actor_person_id }, colleague);
    await button(p, 'Save assignment').click(); await expect(body(p)).toContainText('The request or assignment changed');
    await page.request.post('/fixture/transcript-routing-authority/?candidate=1&read=1'); await button(p, 'Reload assignment').click(); await expect(body(p)).toContainText('Current assignment: Assigned account unavailable');
    await expect(body(p).getByText('Unassigned', { exact: true })).toBeVisible(); await button(p, 'Save assignment').click(); await expect(body(p)).toContainText('Current assignment: Unassigned');
    await button(p, 'Assign to me').click(); await page.request.post('/fixture/transcript-routing-authority/'); await button(p, 'Save assignment').click();
    await expect(body(p)).toContainText('Transcript assignment access changed'); await expect(body(p).getByRole('textbox')).toHaveCount(0); expect(await facts(page)).toEqual(s.before);
    await page.request.post('/fixture/transcript-routing-authority/?restore=1'); await open(s); await button(p, 'Assign to me').click(); await button(p, 'Save assignment').click(); await expect(body(p)).toContainText('Transcript assignment saved.');
    const assigned = await json(p, s.base + 'assignment/', undefined, staff); await button(p, 'Clear assignment').click();
    await page.goto('/portal/student/transcripts/'); await page.getByRole('button', { name: 'Cancel request', exact: true }).click(); await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('cancelled');
    await button(p, 'Save assignment').click(); await expect(button(p, 'Save assignment')).toBeDisabled(); await button(p, 'Reload assignment').click(); await expect(body(p)).toContainText('Finished requests retain their assignment');
    const ended = await json(p, s.base + 'assignment/', undefined, staff); expect(ended.assignee_id).toBe(assigned.assignee_id); expect(ended.version).toBe(assigned.version); expect(await facts(page)).toEqual(s.before);
    await p.goto('/admin/workspace/transcripts/'); await p.getByLabel('Request status', { exact: true }).selectOption('finished'); await expect(p.locator('#directory-results')).toContainText('Cancelled');
});

test('genuine owner requests retain exact office continuation recovery and return position after separate assignment', async ({ page }) => {
    test.setTimeout(150000); const s = await setup(page), p = s.office;
    for (let n = 0; n < 20; n++) {
        const operation = await json(p, '/sis/ui/operation-id/', undefined, staff);
        await json(page, '/portal/api/transcripts/', { request_id: operation.id, student_id: s.ids.student,
            delivery: 'pickup', recipient: '' }, {}, 201);
    }
    const before = await facts(page), reads = [];
    await p.route('**/sis/transcript-worklist/?**', async route => {
        reads.push(Object.fromEntries(new URL(route.request().url()).searchParams));
        return route.continue();
    });
    await p.goto('/admin/workspace/transcripts/');
    await p.getByLabel('Assigned work', { exact: true }).selectOption('unassigned');
    await expect(p.locator('#directory-results tbody tr')).toHaveCount(20);
    let lost = true;
    await p.route('**/sis/transcript-worklist/?**', async route => {
        if (lost && new URL(route.request().url()).searchParams.get('after')) {
            lost = false; reads.push(Object.fromEntries(new URL(route.request().url()).searchParams));
            const result = await route.fetch(); expect(result.status()).toBe(200);
            expect((await result.json()).items).toHaveLength(1); return route.abort('failed');
        }
        return route.fallback();
    });
    await p.getByRole('button', { name: 'Next transcript page', exact: true }).click();
    await expect(p.getByRole('button', { name: 'Retry transcript page', exact: true })).toBeVisible();
    await expect(p.locator('#directory-results tbody tr')).toHaveCount(20);
    await p.locator('#directory-search').fill('unsent private search');
    await p.getByRole('button', { name: 'Retry transcript page', exact: true }).click();
    await expect(p.locator('#directory-results tbody tr')).toHaveCount(1);
    expect(reads.at(-1)).toEqual(reads.at(-2)); expect(reads.at(-1).search).toBe('');
    const cursor = reads.at(-1).after;
    await p.getByRole('button', { name: `Open Record ${s.request.slice(-6)}`, exact: true }).click();
    await expect(button(p, 'Save assignment')).toBeVisible(); await p.getByRole('button', { name: 'Close record', exact: true }).click();
    await expect(p.locator(`[data-transcript-request="${s.request}"]`)).toBeFocused(); expect(reads.at(-1).after).toBe(cursor);
    await p.getByRole('button', { name: `Open Record ${s.request.slice(-6)}`, exact: true }).click();
    await button(p, 'Assign to me').click(); await button(p, 'Save assignment').click();
    await expect(body(p)).toContainText('Transcript assignment saved.'); await p.getByRole('button', { name: 'Close record', exact: true }).click();
    await expect(p.locator('#directory-results')).toContainText('The selected request is no longer on this page');
    await expect(p.locator('#directory-results tbody tr')).toHaveCount(0);
    expect(reads.at(-1).after).toBe(cursor); expect(await facts(page)).toEqual(before);
    await p.getByRole('button', { name: 'Find current transcript requests', exact: true }).click();
    await expect(p.locator('#directory-results tbody tr')).toHaveCount(20);
    expect(reads.at(-1).after).toBe('');
    const state = await json(p, s.base + 'assignment/', undefined, staff);
    expect(state.assignee_id).toBe(state.actor_id);
    expect((await page.request.get('/sis/transcript-worklist/')).status()).toBe(403);
    expect(await facts(page)).toEqual(before);
});

test('actual transcript-duty loss clears current results and an earlier accepted page cannot restore them', async ({ page }) => {
    test.setTimeout(150000); const s = await setup(page), p = s.office;
    await p.goto('/admin/workspace/transcripts/');
    let arrive, release; const received = new Promise(resolve => { arrive = resolve; });
    const gate = new Promise(resolve => { release = resolve; }); let held = true;
    await p.route('**/sis/transcript-worklist/?**', async route => {
        if (!held) return route.continue(); held = false;
        const response = await route.fetch(); expect(response.status()).toBe(200); arrive(); await gate;
        return route.fulfill({ response });
    });
    await p.getByRole('button', { name: 'Refresh transcript page', exact: true }).click(); await received;
    await page.request.post('/fixture/transcript-routing-authority/');
    await p.locator('#directory-search').fill('pickup');
    await p.locator('#directory-search-form').evaluate(form => form.requestSubmit());
    await expect(p.locator('#directory-results')).toContainText('Private transcript results and filters have been cleared');
    const finished = p.waitForResponse(r => r.url().includes('/sis/transcript-worklist/') && r.status() === 200);
    release(); await finished;
    await expect(p.locator('#directory-results tbody tr')).toHaveCount(0);
    await expect(p.locator('#directory-tools')).toBeEmpty(); await expect(p.locator('#directory-search')).toHaveValue('');
    expect(await facts(page)).toEqual(s.before);
});
