const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const editor = page => page.getByRole('region', { name: 'Institutions attended editor', exact: true });
const cards = page => editor(page).locator('details[data-entry]');
const requests = page => page.getByRole('region', { name: /^(Profile update requests|Education update requests)$/ });

async function json(page, path, data, headers = {}, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { ...headers, Accept: 'application/json' } })
        : await post(page, path, data, headers);
    expect(response.status()).toBe(status);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    return response.json();
}
async function officeView(page, application = true) {
    await page.setExtraHTTPHeaders(staff);
    await page.goto(application ? '/admin/workspace/applications/' : '/admin/workspace/people/');
    await page.locator('#directory-search').fill('Fictional'); await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await page.getByRole('button', { name: application ? 'Institutions attended' : 'Educational background', exact: true }).click();
    await expect(editor(page)).toBeVisible();
}
async function setup(page) {
    const ids = await start(page, '?applicant=1&education=1');
    await page.goto('/portal/apply/');
    await page.getByLabel('Choose your academic program').selectOption(ids.program);
    await page.getByLabel('When would you like to begin?').selectOption(ids.term);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await page.getByRole('textbox', { name: 'Your study plans', exact: true }).fill('Fictional application draft retained through background updates.');
    await page.getByRole('button', { name: 'Institutions attended', exact: true }).click();
    return { ids, baseline: await facts(page) };
}
async function add(page, name) {
    await editor(page).getByRole('button', { name: 'Add institution', exact: true }).click();
    const card = cards(page).last();
    await card.getByLabel('Institution name', { exact: true }).fill(name);
    await card.getByLabel('Attended from', { exact: true }).fill('2020-08-01');
    await card.getByLabel('Attended through', { exact: true }).fill('2024-05-31');
    await card.getByLabel('Reported GPA', { exact: true }).fill('7.5');
    await card.getByLabel('Original GPA maximum', { exact: true }).fill('10');
}
async function lose(page, pattern) {
    const state = { command: null, attempts: 0 };
    await page.route(pattern, async route => {
        if (route.request().method() !== 'POST') return route.continue();
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++state.attempts === 1) {
            state.command = data;
            const accepted = await route.fetch(); expect(accepted.ok()).toBe(true);
            return route.abort('failed');
        }
        expect(data).toEqual(state.command); await route.continue();
    });
    state.finish = async () => { expect(state.attempts).toBe(2); await page.unroute(pattern); };
    return state;
}
async function recover(page, control, locked) {
    await control.click();
    const retry = editor(page).getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retry).toBeEnabled(); await expect(locked).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Close institutions', exact: true })).toBeDisabled();
    await retry.click(); await expect(retry).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Close institutions', exact: true })).toBeEnabled();
}
async function review(page, index, outcome, message, interrupted = false) {
    const card = cards(page).nth(index);
    await card.locator(':scope > summary').click();
    await card.getByText('Review entry', { exact: true }).click();
    await card.getByLabel('Message to applicant', { exact: true }).fill(message);
    const lost = interrupted ? await lose(page, '**/education/review/') : null;
    const control = card.getByRole('button', { name: outcome, exact: true });
    if (lost) {
        await recover(page, control, card.getByLabel('Message to applicant', { exact: true }));
        await lost.finish();
    } else await control.click();
    await expect(editor(page)).toContainText(message);
    return lost;
}
async function submitApplication(page) {
    await expect(page.getByRole('textbox', { name: 'Your study plans', exact: true }))
        .toHaveValue('Fictional application draft retained through background updates.');
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('Submitted');
    return (await json(page, '/portal/api/applications/')).items[0].id;
}

test('education correction and independent review connect to admission, offer, matriculation and one charged registration', async ({ page }) => {
    test.setTimeout(120000);
    const { ids, baseline } = await setup(page);
    expect(baseline).toMatchObject({ persons: 2, students: 0, credits: 0, balance_minor: null });
    await add(page, 'Fictional College'); await add(page, 'Fictional University');
    const original = await lose(page, '**/portal/api/education/');
    await recover(page, editor(page).getByRole('button', { name: 'Save background', exact: true }),
        cards(page).first().getByLabel('Reported GPA', { exact: true }));
    await original.finish();
    const application = await submitApplication(page);
    const office = await page.context().newPage(); await officeView(office);
    await review(office, 1, 'Mark reviewed', 'Fictional second institution reviewed independently.');
    const correction = await review(office, 0, 'Request changes', 'Please correct the fictional attendance end date.', true);
    await editor(office).getByRole('button', { name: 'Request an education update', exact: true }).click();
    await requests(office).getByLabel('Instructions visible to the owner', { exact: true }).fill('Fictional education correction and separate reply requested.');
    await requests(office).getByRole('button', { name: 'Send profile update request', exact: true }).click();
    await expect(requests(office).getByRole('article')).toHaveCount(1);
    const requested = await facts(page);
    expect(requested).toMatchObject({ persons: 2, students: 0, credits: 0, balance_minor: null });
    await page.reload();
    await page.getByRole('button', { name: 'Education update requests', exact: true }).click();
    await requests(page).getByLabel('Update for staff', { exact: true }).fill('Fictional owner reply retained during the actual correction.');
    await requests(page).getByRole('button', { name: 'Open educational background', exact: true }).click();
    await cards(page).first().locator(':scope > summary').click();
    await cards(page).first().getByLabel('Attended through', { exact: true }).fill('2024-06-30');
    await editor(page).getByLabel('Reason for update', { exact: true }).fill('Fictional attendance date correction as requested.');
    await page.setViewportSize({ width: 320, height: 1000 });
    expect((await new AxeBuilder({ page }).include('main').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    const revised = await lose(page, '**/portal/api/education/');
    await recover(page, editor(page).getByRole('button', { name: 'Save background', exact: true }),
        cards(page).first().getByLabel('Attended through', { exact: true }));
    await revised.finish();
    const current = await json(page, '/portal/api/education/');
    expect(current.entries.map(row => row.review_status)).toEqual(['unreviewed', 'reviewed']);
    expect(current.entries[0]).toMatchObject({ end_date: '2024-06-30', gpa: '7.5', gpa_max: '10' });
    expect(current.entries[1].feedback).toBe('Fictional second institution reviewed independently.');
    await expect(requests(page).getByLabel('Update for staff', { exact: true })).toHaveValue('Fictional owner reply retained during the actual correction.');
    const corrected = await facts(page);
    await requests(page).getByRole('button', { name: 'Send update for review', exact: true }).click();
    await expect(requests(page)).toContainText('Ready for staff review');
    expect(await facts(page)).toEqual(corrected);
    await page.setViewportSize({ width: 1280, height: 900 });
    await officeView(office);
    await review(office, 0, 'Mark reviewed', 'Fictional revised first institution reviewed.');
    await office.getByRole('button', { name: 'Education update requests', exact: true }).click();
    await expect(requests(office)).toContainText('Ready for staff review');
    await requests(office).getByLabel('Resolution note visible to the owner', { exact: true }).fill('Fictional review and owner follow-up completed separately.');
    const reviewed = await facts(page);
    await requests(office).getByRole('button', { name: 'Save request outcome', exact: true }).click();
    await expect(requests(office).getByRole('article')).toHaveCount(0);
    expect(await facts(page)).toEqual(reviewed);
    const base = `/sis/applications/${application}`;
    const acceptance = await json(office, base + '/decision/review/', { decision: 'accept', reason: 'Fictional independent admission decision.', documents: [] }, staff);
    await json(office, base + '/decision/commit/', { review_token: acceptance.review_token }, staff);
    const offer = await json(office, base + '/offer/review/', { action: 'issue', title: 'Fictional offer', message: 'Fictional welcome.', respond_by: '', reason: 'Fictional required offer.' }, staff);
    await json(office, base + '/offer/commit/', { review_token: offer.review_token }, staff);
    expect((await post(office, base + '/matriculate/review/', { reason: 'Fictional pending offer refusal.' }, staff)).status()).toBe(422);
    await page.reload();
    await page.getByRole('button', { name: /^Admission offer for / }).click();
    await page.getByRole('button', { name: 'Accept offer', exact: true }).click();
    await page.getByRole('button', { name: 'Review', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm', exact: true }).click();
    await expect(page.getByText('Offer accepted', { exact: true })).toBeVisible();
    const matriculate = await json(office, base + '/matriculate/review/', { reason: 'Fictional reviewed matriculation.' }, staff);
    await json(office, base + '/matriculate/commit/', { review_token: matriculate.review_token }, staff, 201);
    await register(page);
    const registered = await facts(page);
    expect(registered).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 });
    const latest = await json(page, '/portal/api/education/');
    expect(latest.entries.every(row => row.review_status === 'reviewed')).toBe(true);
    await json(page, '/portal/api/education/', original.command);
    await json(page, '/portal/api/education/', revised.command);
    await json(office, `/sis/ui/people/${ids.person}/education/review/`, correction.command, staff);
    expect(await json(page, '/portal/api/education/')).toEqual(latest);
    expect(await facts(page)).toEqual(registered);
    await page.goto('/portal/student/profile/');
    await page.getByRole('button', { name: 'Institutions attended', exact: true }).click();
    await expect(cards(page)).toHaveCount(2);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('stale background drafts and revoked review authority preserve later corrections and exact original review receipts', async ({ page }) => {
    test.setTimeout(120000);
    const { ids } = await setup(page);
    await add(page, 'Fictional College');
    await add(page, 'Fictional second institution');
    const opening = await lose(page, '**/portal/api/education/');
    await recover(page, editor(page).getByRole('button', { name: 'Save background', exact: true }),
        cards(page).first().getByLabel('Institution name', { exact: true }));
    await opening.finish();
    await cards(page).first().locator(':scope > summary').click();
    await cards(page).first().getByLabel('Attended through', { exact: true }).fill('2024-06-30');
    await cards(page).nth(1).locator(':scope > summary').click();
    await cards(page).nth(1).getByLabel('Field of study', { exact: true }).fill('Fictional conflicting draft field');
    await editor(page).getByLabel('Reason for update', { exact: true }).fill('Fictional preserved stale date correction.');
    const office = await page.context().newPage(); await officeView(office, false);
    const staffPath = `/sis/ui/people/${ids.person}/education/`;
    const current = await json(office, staffPath, undefined, staff);
    const entries = current.entries.map(({ review_status, feedback, ...entry }, index) =>
        index === 1 ? { ...entry, major: 'Fictional newer saved field' } : entry);
    await json(office, staffPath, { entries, reason: 'Fictional independent saved institution correction.', version: current.version }, staff);
    await officeView(office, false);
    const requested = await review(office, 0, 'Request changes', 'Fictional intervening attendance review.', true);
    const before = await facts(page);
    const stale = page.waitForResponse(r => r.url().endsWith('/portal/api/education/') && r.request().method() === 'POST');
    await editor(page).getByRole('button', { name: 'Save background', exact: true }).click();
    expect((await stale).status()).toBe(409);
    await expect(editor(page).getByLabel('Reason for update', { exact: true })).toBeEnabled();
    await expect(editor(page).getByLabel('Reason for update', { exact: true })).toHaveValue('Fictional preserved stale date correction.');
    expect(await facts(page)).toEqual(before);
    const compare = editor(page).getByRole('button', { name: 'Compare saved educational background', exact: true });
    await expect(editor(page).getByRole('button', { name: 'Save background', exact: true })).toBeDisabled();
    await page.route('**/portal/api/education/', route => route.fulfill({ status: 503 }), { times: 1 });
    await compare.press('Enter');
    await expect(editor(page).getByText('Saved educational background could not be checked. Your draft is still here.')).toBeFocused();
    await expect(cards(page).first().getByLabel('Attended through', { exact: true })).toHaveValue('2024-06-30');
    await compare.press('Enter');
    const differences = editor(page).getByRole('list', { name: 'Institutions changed in both versions' });
    await expect(differences).toContainText('Fictional conflicting draft field');
    await expect(differences).toContainText('Fictional newer saved field');
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('main').withTags(['wcag2a', 'wcag2aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await editor(page).getByRole('button', { name: 'Keep independent education edits', exact: true }).press('Enter');
    await expect(editor(page).getByRole('button', { name: 'Save background', exact: true })).toBeFocused();
    await expect(editor(page).getByLabel('Reason for update', { exact: true })).toHaveValue('Fictional preserved stale date correction.');
    await expect(cards(page).first()).toContainText('Fictional intervening attendance review.');
    await expect(cards(page).nth(1).getByLabel('Field of study', { exact: true })).toHaveValue('Fictional newer saved field');
    expect(await facts(page)).toEqual(before);
    await editor(page).getByRole('button', { name: 'Save background', exact: true }).click();
    await expect(editor(page).getByLabel('Reason for update', { exact: true })).toHaveValue('');
    await expect(cards(page).first().getByLabel('Attended through', { exact: true })).toHaveValue('2024-06-30');
    const updated = await json(page, '/portal/api/education/');
    expect(updated.entries[0].review_status).toBe('unreviewed');
    await cards(office).first().locator(':scope > summary').click();
    await cards(office).first().getByText('Review entry', { exact: true }).click();
    await cards(office).first().getByLabel('Message to applicant', { exact: true }).fill('Fictional denied private review draft.');
    const corrected = await facts(page);
    await page.request.post('/fixture/education-authority/');
    await cards(office).first().getByRole('button', { name: 'Mark reviewed', exact: true }).click();
    await expect(editor(office).getByRole('textbox')).toHaveCount(0);
    await expect(editor(office)).not.toContainText('Fictional College');
    expect(await facts(page)).toEqual(corrected);
    await page.request.post('/fixture/education-authority/?restore=1');
    await officeView(office, false);
    await review(office, 0, 'Mark reviewed', 'Fictional fresh authorized review.', true);
    const complete = await facts(page);
    const latest = await json(page, '/portal/api/education/');
    expect(latest.entries[0]).toMatchObject({ end_date: '2024-06-30', review_status: 'reviewed', feedback: 'Fictional fresh authorized review.' });
    await json(page, '/portal/api/education/', opening.command);
    await json(office, `/sis/ui/people/${ids.person}/education/review/`, requested.command, staff);
    expect(await json(page, '/portal/api/education/')).toEqual(latest);
    expect(await facts(page)).toEqual(complete);
    expect(complete).toMatchObject({ persons: 2, students: 0, credits: 0, balance_minor: null });
    expect((await post(page, `/sis/ui/people/${ids.person}/education/review/`, requested.command)).status()).toBe(403);
    expect((await post(page, '/portal/api/education/', opening.command, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get('/portal/api/education/', { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
});

test('education revisions verify an interrupted owner save and staff review after a later correction', async ({ page }) => {
    test.setTimeout(180000);
    const { ids } = await setup(page);
    async function verify(browser, pattern, label, version, action) {
        const lost = await lose(browser, pattern);
        await editor(browser).getByRole('button', { name: label, exact: true }).click();
        const check = editor(browser).getByRole('button', { name: 'Check saved education action', exact: true });
        await expect(check).toBeVisible();
        await expect(check).toBeEnabled();
        const before = await facts(page);
        const result = browser.waitForResponse(response => response.url().endsWith('/education/receipt/'));
        await check.press('Enter');
        const response = await result;
        expect(response.status()).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        const data = await response.json();
        expect(data.receipt).toMatchObject({ action, version, person_id: ids.person });
        expect(JSON.stringify(data)).not.toMatch(/Fictional|entries|intent|feedback|reason|actor_id/);
        await expect(editor(browser)).toContainText('Education revision · ' + version);
        expect(lost.attempts).toBe(1);
        await browser.unroute(pattern);
        expect(await facts(page)).toEqual(before);
    }
    await add(page, 'Fictional College');
    await verify(page, '**/portal/api/education/', 'Save background', 1, 'details_updated');
    await expect(page.getByRole('textbox', { name: 'Your study plans', exact: true }))
        .toHaveValue('Fictional application draft retained through background updates.');
    const office = await page.context().newPage();
    await officeView(office, false);
    const card = cards(office).first();
    await card.locator(':scope > summary').click();
    await card.getByText('Review entry', { exact: true }).click();
    await card.getByLabel('Message to applicant', { exact: true }).fill('Fictional correction request.');
    await verify(office, '**/education/review/', 'Request changes', 2, 'changes_requested');
    const endpoint = '/portal/api/education/';
    const current = await json(page, endpoint);
    const entries = current.entries.map(({ review_status, feedback, ...entry }) => ({ ...entry, major: 'Music' }));
    await json(page, endpoint, { version: 2, entries, reason: 'Fictional later correction.' });
    const after = await facts(page);
    await page.goto('/portal/student/profile/');
    await page.getByRole('button', { name: 'Institutions attended', exact: true }).click();
    async function find(browser, version, label) {
        const panel = editor(browser).locator('details').filter({ hasText: 'Find my education receipt' });
        await panel.locator('summary').press('Enter');
        const input = panel.getByLabel('Education revision', { exact: true });
        await input.fill(String(version));
        await input.press('Enter');
        await expect(panel).toContainText(label);
        await expect(panel).not.toContainText('Fictional');
        await expect(editor(browser)).toContainText('Education revision · 3');
    }
    await find(page, 1, 'Institutions updated');
    await officeView(office, false);
    await find(office, 2, 'Changes requested');
    expect(await json(page, endpoint + 'receipt/', { version: 2 })).toEqual({ receipt: null });
    expect((await post(page, endpoint + 'receipt/', { version: 1 }, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await json(page, endpoint)).entries[0].major).toBe('Music');
    expect(await facts(page)).toEqual(after);
});

test('an accepted education save waits for the correct current revision and can recover by checking the original receipt', async ({ page }) => {
    const { ids } = await setup(page);
    const endpoint = '/portal/api/education/';
    const stale = await json(page, endpoint);
    expect(stale).toMatchObject({ person_id: ids.person, version: 0 });
    await add(page, 'Fictional College');
    let writes = 0, returnedStale = false;
    await page.route('**/portal/api/education/', async route => {
        if (route.request().method() === 'POST') {
            writes++;
            return route.continue();
        }
        if (writes && !returnedStale) {
            returnedStale = true;
            return route.fulfill({ json: stale });
        }
        await route.continue();
    });
    await editor(page).getByRole('button', { name: 'Save background', exact: true }).click();
    const check = editor(page).getByRole('button', { name: 'Check saved education action', exact: true });
    await expect(check).toBeEnabled();
    await check.click();
    await expect(editor(page)).toContainText('Education revision · 1');
    await expect(editor(page)).toContainText('Fictional College');
    expect(writes).toBe(1);
    expect(returnedStale).toBe(true);
    await page.unroute('**/portal/api/education/');
    const saved = await json(page, endpoint);
    const afterSave = await facts(page);
    const formatOnly = saved.entries.map(({ review_status, feedback, ...entry }) => ({ ...entry, institution: ' Fictional College ' }));
    expect(await json(page, endpoint, { entries: formatOnly, version: 1, reason: 'Fictional formatting change.' }))
        .toEqual({ status: 'saved', version: 1 });
    const wrongPerson = { 'X-Profile-Person': '01J00000000000000000000007' };
    expect((await page.request.get(endpoint, { headers: wrongPerson })).status()).toBe(403);
    expect((await post(page, endpoint, { entries: [], version: 1, reason: 'Fictional stale tab.' }, wrongPerson)).status()).toBe(403);
    expect((await post(page, endpoint + 'receipt/', { version: 1 }, wrongPerson)).status()).toBe(403);
    expect(await json(page, endpoint)).toEqual(saved);
    expect(await facts(page)).toEqual(afterSave);
});

test('a browser response for another person clears education details for both owner and staff', async ({ page }) => {
    const { ids } = await setup(page);
    await page.getByRole('button', { name: 'Close institutions', exact: true }).click();
    const injectOtherPerson = async browser => browser.route('**/education/', async route => {
        const real = await route.fetch();
        const snapshot = await real.json();
        expect(snapshot.person_id).toBe(ids.person);
        await route.fulfill({ response: real, json: { ...snapshot, person_id: '01J00000000000000000000007',
            entries: [{ key: 'other', institution: 'Fictional other private college' }] } });
    });
    await injectOtherPerson(page);
    await page.getByRole('button', { name: 'Institutions attended', exact: true }).click();
    const office = await page.context().newPage();
    await injectOtherPerson(office);
    await officeView(office, false);
    for (const browser of [page, office]) {
        await expect(editor(browser).getByRole('alert')).toHaveText('Educational background is not available for this account.');
        await expect(editor(browser)).not.toContainText('Fictional other private college');
        await expect(editor(browser).getByRole('button', { name: 'Add institution' })).toHaveCount(0);
    }
});
