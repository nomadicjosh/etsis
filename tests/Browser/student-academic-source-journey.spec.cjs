const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional confidential verified academic source evidence.';
const payload = req => JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json'));
const preserved = f => ({ persons: f.persons, students: f.students, enrollment: f.enrollment_id, credit: f.credit_id,
    status: f.enrollment_status, account: f.account_id, balance: f.balance_minor, financial: f.financial_digest });
async function json(page, path, data, headers = staff, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } })
        : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function setup(page) {
    const ids = await start(page, '?academic_sources=1'); await register(page);
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await office.goto('/admin/');
    const base = `/sis/sections/${ids.section}/students/${ids.student}/`;
    const choices = await json(office, base + 'grade-choices/', { enrollment_id: (await facts(page)).enrollment_id });
    const grade = await json(office, `/sis/sections/${ids.section}/final-grades/review/`, { student_id: ids.student,
        enrollment_id: choices.enrollment_id, grade_id: choices.items.find(row => row.code === 'A').id, version: 0, initial_only: true });
    await json(office, `/sis/sections/${ids.section}/final-grades/commit/`, { student_id: ids.student, review_token: grade.review_token });
    const before = await facts(page); expect(before).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 });
    return { ids, office, base, before };
}
async function record(s) {
    const { office } = s; await office.goto('/admin/workspace/students/');
    await office.locator('#directory-search').fill('Fictional'); await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await button(office, 'View transcript').click(); await button(office, 'Review final grade').click();
    await expect(button(office, 'Academic details')).toBeVisible();
}
async function course(s) {
    const { office, ids } = s; await record(s); await button(office, 'Correct awarded course').click();
    await body(office).getByRole('searchbox', { name: 'Find another course', exact: true }).fill(ids.replacement_code);
    await button(office, 'Find course').click(); await button(office, 'Use course').click();
    await body(office).getByRole('combobox', { name: 'Accepted course publication', exact: true }).selectOption(ids.replacement_version);
    await body(office).getByLabel('Reason and course-publication evidence', { exact: false }).fill(reason);
    await button(office, 'Review course change').click(); await expect(button(office, 'Confirm course change')).toBeVisible();
}
async function dates(s, completed = '2027-08-19') {
    const { office, ids } = s; await record(s); await button(office, 'Academic details').click();
    await body(office).getByRole('combobox', { name: 'Academic posting term', exact: true }).selectOption(ids.posting_term);
    await body(office).getByLabel('Actual completion date (blank marks unknown)', { exact: true }).fill(completed);
    await body(office).getByLabel('Reason for academic correction', { exact: false }).fill(reason);
    await button(office, 'Review details').click(); await expect(button(office, 'Confirm details')).toBeVisible();
}
async function recover(s, part, label, failedRead = false, checkSaved = false) {
    const { office, base } = s; let command, receipt, attempts = 0, interrupt = false;
    if (failedRead) await office.route('**' + base + 'grade-choices/', async route => {
        if (interrupt) { interrupt = false; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted current academic read.' } }); }
        await route.continue();
    });
    const path = '**' + base + part + '/commit/';
    await office.route(path, async route => {
        const data = payload(route.request());
        if (++attempts === 1) {
            command = data; const reply = await route.fetch(); expect(reply.status()).toBe(200); receipt = await reply.json();
            if (!failedRead) return route.abort('failed');
            interrupt = true; return route.fulfill({ response: reply });
        }
        expect(data).toEqual(command); await route.continue();
    });
    await button(office, label).click(); const retry = button(office, 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(button(office, part === 'course-publication' ? 'Revise course change' : 'Revise details')).toBeDisabled();
    await office.keyboard.press('Escape'); await expect(office.locator('#record-drawer')).toBeVisible();
    if (checkSaved) {
        const course = part === 'course-publication';
        await button(office, course ? 'Check saved course publication decision' : 'Check saved academic correction').press('Enter');
        await expect(body(office).getByRole('heading', { name:course ? 'Saved course publication decision' : 'Saved academic correction',exact:true })).toBeFocused();
        await expect(body(office)).toContainText(course ? s.ids.replacement_code : '2027-08-19');
        await expect(body(office)).not.toContainText(reason);
        expect(await body(office).evaluate(element => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
        const scan = await new AxeBuilder({ page:office }).include('#record-drawer')
            .withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();
        expect(scan.violations).toEqual([]);
        await button(office, 'Read current grade record').click();
    } else {
        await retry.focus(); await office.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
    }
    await expect(button(office, 'Academic details')).toBeVisible(); expect(attempts).toBe(checkSaved ? 1 : 2);
    await office.unroute(path); if (failedRead) await office.unroute('**' + base + 'grade-choices/');
    return { command, receipt, part };
}
async function prepare(s, requestBase) {
    const review = await json(s.office, requestBase + 'review/', {});
    const command = { operation_id: review.operation_id, revision: review.revision, review_token: review.review_token,
        layout_code: review.layout.code, release_reviewed: true };
    const document = await json(s.office, requestBase + 'prepare/', command, staff, 201); return { command, document };
}
async function artifacts(s, requestBase, document) {
    const base = requestBase + `documents/${document}/`;
    const html = await s.office.request.get(base + 'view/', { headers: staff });
    expect(html.status()).toBe(200); expect(html.headers()['cache-control']).toContain('no-store');
    const pdf = await post(s.office, base + 'pdf/', {}, staff); expect(pdf.status()).toBe(200);
    const bytes = await pdf.body(); expect(bytes.subarray(0, 5).toString()).toBe('%PDF-'); return { html: await html.body(), pdf: bytes };
}
async function owner(s, page) {
    const transcript = await json(page, `/portal/api/students/${s.ids.student}/transcript/`, undefined, {});
    expect(JSON.stringify(transcript)).not.toContain('confidential');
    return transcript.items[0];
}
test('corrected awarded courses and academic dates reach current owner copies while original transcripts and receipts retain earlier facts', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page), { office, ids, base } = s;
    await page.goto('/portal/student/transcripts/'); await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('pending');
    const requestId = (await json(page, '/portal/api/transcript-context/', undefined, {})).transcript_requests[0].id;
    const requestBase = `/sis/transcript-requests/${requestId}/`, original = await prepare(s, requestBase);
    const bytes = await artifacts(s, requestBase, original.document.id); expect(bytes.html.toString()).toContain(ids.course_code);
    const documentBase = requestBase + `documents/${original.document.id}/`;
    const deliveryInput = { version: 1, delivered_at: '2027-08-20T17:00:00Z', evidence: 'Fictional actual pickup evidence.' };
    const delivery = await json(office, documentBase + 'delivery-review/', deliveryInput);
    await course(s); const corrected = await recover(s, 'course-publication', 'Confirm course change', false, true);
    await dates(s); await office.setViewportSize({ width: 320, height: 1000 });
    expect((await new AxeBuilder({ page: office }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await body(office).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
    const dated = await recover(s, 'academic-details', 'Confirm details', true, true);
    const current = await owner(s, page); expect(current).toMatchObject({ course_code: ids.replacement_code, grade_code: 'A',
        attempted_milli: 3000, completed_milli: 3000, term_code: '27/SP' });
    expect((await json(office, base + 'grade-choices/', { enrollment_id: s.before.enrollment_id })).completed_on).toBe('2027-08-19');
    expect(preserved(await facts(page))).toEqual(preserved(s.before));
    await json(office, documentBase + 'deliver/', { ...deliveryInput, ...delivery }, staff, 409);
    expect(await artifacts(s, requestBase, original.document.id)).toEqual(bytes);
    await json(office, requestBase + 'prepare/', original.command, staff, 201);
    const fresh = await prepare(s, requestBase), freshBytes = await artifacts(s, requestBase, fresh.document.id);
    expect(fresh.document.id).not.toBe(original.document.id); expect(freshBytes.html.toString()).toContain(ids.replacement_code);
    await dates(s, ''); const cleared = await recover(s, 'academic-details', 'Confirm details');
    const final = await facts(page); expect(preserved(final)).toEqual(preserved(s.before));
    expect((await json(office, base + 'grade-choices/', { enrollment_id: s.before.enrollment_id })).completed_on).toBeNull();
    await record(s); await button(office, 'Academic details').click();
    await button(office, 'Find saved academic correction').click();
    const reference = body(office).getByRole('textbox', { name:'Academic correction reference', exact:true });
    await reference.fill('00000000000000000000000001'); await reference.press('Enter');
    await expect(body(office).getByRole('alert')).toContainText('Could not read a saved academic correction');
    await reference.fill(dated.receipt.operation_id); await reference.press('Enter');
    await expect(body(office).getByRole('heading', { name:'Saved academic correction', exact:true })).toBeFocused();
    await expect(body(office)).toContainText('2027-08-19');
    await expect(body(office)).toContainText('27/SP');
    const currentDates = body(office).getByRole('region', { name: 'Current academic dates and posting term', exact: true });
    await expect(currentDates).not.toContainText('2027-08-19');
    await expect(currentDates).toContainText('27/SP');
    const source = await json(office, base + 'grade-choices/', { enrollment_id: s.before.enrollment_id });
    const receiptPath = base + `academic-dates/${source.enrollment_id}/receipts/${dated.receipt.operation_id}/`;
    expect((await json(office, receiptPath)).changes.completed_on.after).toBe('2027-08-19');
    expect((await json(office, receiptPath)).current).toMatchObject({ completed_on: null, posting_term_code: '27/SP' });
    await json(page, receiptPath, undefined, {}, 403);
    await record(s);
    await button(office, 'Find saved course publication decision').click();
    const courseRef = body(office).getByRole('textbox', {name:'Course publication decision reference',exact:true});
    await courseRef.fill(dated.receipt.operation_id); await courseRef.press('Enter');
    await expect(body(office).getByRole('alert')).toContainText('Could not read a saved course publication decision');
    await courseRef.fill(corrected.receipt.operation_id); await courseRef.press('Enter');
    await expect(body(office).getByRole('heading',{name:'Saved course publication decision',exact:true})).toBeFocused();
    await expect(body(office)).toContainText(ids.replacement_code);
    await expect(body(office).getByRole('region', { name: 'Current awarded course publication', exact: true }))
        .toContainText(ids.replacement_code);
    const courseReceipt = base + `course-publication/${source.enrollment_id}/receipts/${corrected.receipt.operation_id}/`;
    expect((await json(office, courseReceipt)).kind).toBe('corrected');
    await json(page, courseReceipt, undefined, {}, 403);
    await office.route('**' + courseReceipt, async route => {
        const response = await route.fetch();
        const saved = await response.json();
        await route.fulfill({ response, json: { ...saved, current: { ...saved.current, version: saved.first_version - 1 } } });
    }, { times: 1 });
    await courseRef.press('Enter');
    await expect(body(office)).toContainText('Private workflow details have been cleared');
    await expect(body(office).getByRole('region', { name: 'Current awarded course publication', exact: true })).toHaveCount(0);

    for (const accepted of [corrected, dated, cleared]) expect(await json(office, base + accepted.part + '/commit/', accepted.command)).toEqual(accepted.receipt);
    expect(await facts(page)).toEqual(final); expect((await json(office, base + 'grade-choices/', { enrollment_id: s.before.enrollment_id })).completed_on).toBeNull();
    expect(await artifacts(s, requestBase, original.document.id)).toEqual(bytes); expect(await artifacts(s, requestBase, fresh.document.id)).toEqual(freshBytes);
    expect((await post(page, base + 'academic-details/commit/', dated.command)).status()).toBe(403);
    expect((await post(office, base + 'course-publication/commit/', corrected.command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await facts(page)).toEqual(final); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('competing academic corrections and revoked independent source duties preserve later records and require fresh reviews', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page), { office, base, ids } = s; await dates(s);
    const source = await json(office, base + 'grade-choices/', { enrollment_id: s.before.enrollment_id });
    const competing = await json(office, base + 'academic-details/review/', { enrollment_id: source.enrollment_id,
        version: source.current_version, academic_on: source.academic_on, completed_on: '2027-08-18',
        posting_term_id: source.posting_term_id, effective_on: '2027-08-20', reason });
    const receipt = await json(office, base + 'academic-details/commit/', { review_token: competing.review_token });
    const before = await facts(page); await button(office, 'Confirm details').click(); await expect(button(office, 'Confirm details')).toBeDisabled();
    expect(await facts(page)).toEqual(before); await button(office, 'Revise details').click();
    await expect(body(office).getByLabel('Actual completion date (blank marks unknown)', { exact: true })).toHaveValue('2027-08-19');
    await expect(body(office).getByLabel('Reason for academic correction', { exact: false })).toHaveValue(reason);
    await button(office, 'Review details').click(); await page.request.post('/fixture/academic-source-authority/?kind=placement');
    await button(office, 'Confirm details').click(); await expect(body(office)).toContainText('Private workflow details have been cleared');
    await expect(body(office)).not.toContainText(reason); expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/academic-source-authority/?kind=placement&restore=1'); await course(s);
    await page.request.post('/fixture/academic-source-authority/?kind=course');
    await button(office, 'Confirm course change').click(); await expect(body(office)).toContainText('Private workflow details have been cleared');
    expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/academic-source-authority/?kind=course&restore=1'); await course(s);
    const corrected = await recover(s, 'course-publication', 'Confirm course change', true); const final = await facts(page);
    expect(preserved(final)).toEqual(preserved(s.before)); expect(await owner(s, page)).toMatchObject({ course_code: ids.replacement_code });
    expect((await json(office, base + 'grade-choices/', { enrollment_id: s.before.enrollment_id })).completed_on).toBe('2027-08-18');
    expect(await json(office, base + 'academic-details/commit/', { review_token: competing.review_token })).toEqual(receipt);
    expect(await json(office, base + 'course-publication/commit/', corrected.command)).toEqual(corrected.receipt);
    expect(await facts(page)).toEqual(final); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
