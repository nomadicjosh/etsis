const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const panel = page => page.getByRole('region', { name: 'Profile update requests', exact: true });
const identity = page => panel(page).getByRole('region', { name: 'Current recorded identity', exact: true });
const field = (page, name) => panel(page).getByRole('textbox', { name, exact: true });
async function json(page, path, data, headers = {}, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } })
        : await post(page, path, data, headers);
    expect(response.status()).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function officeView(page, name = 'Fictional Browser Student') {
    await page.setExtraHTTPHeaders(staff); await page.goto('/admin/workspace/people/');
    await page.locator('#directory-search').fill('Fictional'); await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name, exact: true }).click();
    await page.getByRole('button', { name: 'Contact information', exact: true }).click();
}
async function requestIdentity(page) {
    await panel(page).getByRole('button', { name: 'Request a profile update', exact: true }).click();
    await panel(page).getByLabel('Information to update', { exact: true }).selectOption('identity');
    await panel(page).getByLabel('Instructions visible to the owner', { exact: true }).fill('Please review your fictional recorded name.');
    await panel(page).getByRole('button', { name: 'Send profile update request', exact: true }).click();
    await expect(panel(page).getByRole('article')).toHaveCount(1);
}
async function edit(page, name, reason) {
    await panel(page).getByRole('button', { name: 'Review recorded identity', exact: true }).click();
    await panel(page).getByRole('button', { name: 'Edit person names', exact: true }).click();
    await field(page, 'Given name').fill(name); await field(page, 'Reason for profile correction').fill(reason);
}
async function lose(page, pattern) {
    const state = { attempts: 0, command: null };
    await page.route(pattern, async route => {
        if (route.request().method() !== 'POST') return route.continue();
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++state.attempts === 1) {
            state.command = command; const response = await route.fetch(); expect(response.status()).toBe(200);
            return route.abort('failed');
        }
        expect(command).toEqual(state.command); await route.continue();
    });
    state.finish = async () => { expect(state.attempts).toBe(2); await page.unroute(pattern); };
    return state;
}
async function save(page, name, interrupted = false) {
    const state = interrupted ? await lose(page, '**/profile/') : null;
    const commands = [];
    if (!state) await page.route('**/profile/', async route => {
        if (route.request().method() === 'POST') commands.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        await route.continue();
    });
    await panel(page).getByRole('button', { name: 'Save person names', exact: true }).click();
    if (state) {
        const retry = panel(page).getByRole('button', { name: 'Retry original request', exact: true });
        await expect(retry).toBeEnabled(); await expect(field(page, 'Given name')).toBeDisabled();
        await expect(field(page, 'Reason for profile correction')).toBeDisabled();
        await expect(panel(page).getByRole('button', { name: 'Back to identity review', exact: true })).toBeDisabled();
        await retry.click(); await expect(retry).toHaveCount(0); await state.finish();
    }
    await expect(field(page, 'Given name')).toHaveCount(0); await expect(identity(page)).toContainText(name);
    if (!state) await page.unroute('**/profile/');
    return state?.command || commands[0];
}
async function prepare(page, base) {
    const review = await json(page, base + 'review/', {}, staff);
    const command = { operation_id: review.operation_id, revision: review.revision, review_token: review.review_token,
        release_reviewed: true, layout_code: review.layout.code };
    const document = await json(page, base + 'prepare/', command, staff, 201);
    return { command, document };
}
async function artifacts(page, base, id) {
    const path = `${base}documents/${id}/`;
    const html = await page.request.get(path + 'view/', { headers: staff });
    expect(html.status()).toBe(200); expect(html.headers()['cache-control']).toContain('no-store');
    const pdf = await post(page, path + 'pdf/', {}, staff); expect(pdf.status()).toBe(200);
    const bytes = await pdf.body(); expect(bytes.subarray(0, 5).toString()).toBe('%PDF-');
    return { html: await html.body(), pdf: bytes };
}

test('verified name follow-up preserves canonical registration and original transcript bytes while fresh copies use the corrected identity', async ({ page }) => {
    test.setTimeout(120000);
    const ids = await start(page, '?identity=1'); await register(page);
    const registered = await facts(page);
    expect(registered).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 });
    const owner = await json(page, '/portal/api/me/');
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('pending');
    const request = (await json(page, '/portal/api/me/')).transcript_requests[0].id;
    const office = await page.context().newPage(); await officeView(office);
    const accountBefore = await json(office, `/sis/ui/people/${ids.person}/account/`, undefined, staff);
    const base = `/sis/transcript-requests/${request}/`;
    const original = await prepare(office, base);
    const bytes = await artifacts(office, base, original.document.id);
    expect(bytes.html.toString()).toContain('Fictional Browser Student');
    const stale = await json(office, base + 'review/', {}, staff);
    const baseline = await facts(page);
    await requestIdentity(office); expect(await facts(page)).toEqual(baseline);
    await page.goto('/portal/student/profile/');
    await panel(page).getByRole('button', { name: 'Review recorded identity', exact: true }).click();
    await expect(identity(page)).toContainText('Browser Student');
    await panel(page).getByLabel('Update for staff', { exact: true }).fill('Please correct my fictional given name after separate verification.');
    await panel(page).getByRole('button', { name: 'Send update for review', exact: true }).click();
    await expect(panel(page)).toContainText('Ready for staff review');
    expect(await facts(page)).toEqual(baseline);
    await panel(office).getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await expect(panel(office)).toContainText('Ready for staff review');
    await panel(office).getByLabel('Resolution note visible to the owner', { exact: true }).fill('Fictional verified name correction completed separately.');
    await edit(office, 'Fictional Corrected', 'Fictional verified evidence for the canonical name correction.');
    await office.setViewportSize({ width: 320, height: 1000 });
    expect((await new AxeBuilder({ page: office }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    const correction = await save(office, 'Fictional Corrected', true);
    await expect(panel(office).getByLabel('Resolution note visible to the owner', { exact: true })).toHaveValue('Fictional verified name correction completed separately.');
    await expect(panel(office)).toContainText('Ready for staff review');
    const corrected = await facts(page);
    expect(corrected).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000,
        enrollment_id: registered.enrollment_id, credit_id: registered.credit_id, financial_digest: registered.financial_digest });
    const current = await json(page, '/portal/api/me/');
    expect(current.person).toMatchObject({ id: owner.person.id, given_name: 'Fictional Corrected', family_name: 'Browser Student', institutional_id: owner.person.institutional_id });
    const accountAfter = await json(office, `/sis/ui/people/${ids.person}/account/`, undefined, staff);
    expect(accountAfter).toMatchObject({ email: accountBefore.email, username: accountBefore.username, sign_in_enabled: accountBefore.sign_in_enabled });
    expect(accountAfter.version).toBeGreaterThan(accountBefore.version);
    const old = await json(office, `${base}documents/${original.document.id}/`, undefined, staff);
    expect(old.academic_changed).toBe(true); expect(old.snapshot.student.name).toContain('Fictional Browser Student');
    expect(await artifacts(office, base, original.document.id)).toEqual(bytes);
    await json(office, base + 'prepare/', original.command, staff, 201);
    expect((await post(office, base + 'prepare/', { operation_id: stale.operation_id, revision: stale.revision,
        review_token: stale.review_token, release_reviewed: true, layout_code: stale.layout.code }, staff)).status()).toBe(409);
    await panel(office).getByRole('button', { name: 'Save request outcome', exact: true }).click();
    await expect(panel(office).getByRole('article')).toHaveCount(0);
    expect(await facts(page)).toEqual(corrected);
    const fresh = await prepare(office, base);
    expect(fresh.document.id).not.toBe(original.document.id);
    expect((await artifacts(office, base, fresh.document.id)).html.toString()).toContain('Fictional Corrected Browser Student');
    const complete = await facts(page);
    await json(office, `/sis/ui/people/${ids.person}/profile/`, correction, staff);
    expect(await facts(page)).toEqual(complete);
    expect((await json(page, '/portal/api/me/')).person).toEqual(current.person);
    expect(await artifacts(office, base, original.document.id)).toEqual(bytes);
    expect((await post(page, `/sis/ui/people/${ids.person}/profile/`, correction)).status()).toBe(403);
    expect((await post(office, `/sis/ui/people/${ids.person}/profile/`, correction, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get('/portal/api/profile-update-requests/identity/', { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('stale and revoked identity edits keep later verified names while original receipts preserve canonical academic and financial facts', async ({ page }) => {
    test.setTimeout(120000);
    const ids = await start(page, '?identity=1'); await register(page);
    const registered = await facts(page);
    const office = await page.context().newPage(); await officeView(office); await requestIdentity(office);
    const other = await page.context().newPage(); await officeView(other);
    await edit(other, 'Fictional Stale', 'Fictional stale name correction draft.');
    await edit(office, 'Fictional First', 'Fictional first verified correction.');
    const original = await save(office, 'Fictional First');
    const first = await facts(page);
    const refused = other.waitForResponse(r => r.url().endsWith('/profile/') && r.request().method() === 'POST');
    await panel(other).getByRole('button', { name: 'Save person names', exact: true }).click();
    expect((await refused).status()).toBe(409);
    await expect(field(other, 'Given name')).toBeEnabled(); await expect(field(other, 'Given name')).toHaveValue('Fictional Stale');
    await expect(field(other, 'Reason for profile correction')).toHaveValue('Fictional stale name correction draft.');
    expect(await facts(page)).toEqual(first);
    await panel(other).getByRole('button', { name: 'Back to identity review', exact: true }).click();
    await expect(identity(other)).toContainText('Fictional First');
    await panel(other).getByRole('button', { name: 'Edit person names', exact: true }).click();
    await field(other, 'Given name').fill('Fictional Denied');
    await field(other, 'Reason for profile correction').fill('Fictional unaccepted private correction.');
    await page.request.post('/fixture/profile-authority/');
    await panel(other).getByRole('button', { name: 'Save person names', exact: true }).click();
    await expect(panel(other).getByRole('textbox')).toHaveCount(0);
    await expect(panel(other)).not.toContainText('Fictional First');
    await expect(panel(other)).not.toContainText('Please review your fictional recorded name.');
    expect(await facts(page)).toEqual(first);
    await page.request.post('/fixture/profile-authority/?restore=1');
    await officeView(other, 'Fictional First Browser Student');
    await edit(other, 'Fictional Account Denied', 'Fictional independently refused account correction.');
    await page.request.post('/fixture/identity-account-authority/');
    await panel(other).getByRole('button', { name: 'Save person names', exact: true }).click();
    await expect(panel(other).getByRole('textbox')).toHaveCount(0);
    expect(await facts(page)).toEqual(first);
    await page.request.post('/fixture/identity-account-authority/?restore=1');
    await officeView(other, 'Fictional First Browser Student');
    await edit(other, 'Fictional Second', 'Fictional fresh authorized second correction.');
    await save(other, 'Fictional Second', true);
    const second = await facts(page);
    expect(second).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000,
        enrollment_id: registered.enrollment_id, credit_id: registered.credit_id, financial_digest: registered.financial_digest });
    await json(office, `/sis/ui/people/${ids.person}/profile/`, original, staff);
    expect((await json(page, '/portal/api/me/')).person.given_name).toBe('Fictional Second');
    expect(await facts(page)).toEqual(second);
    await panel(other).getByLabel('Resolution note visible to the owner', { exact: true }).fill('Fictional later correction reviewed; original receipts retained.');
    await panel(other).getByRole('button', { name: 'Save request outcome', exact: true }).click();
    await expect(panel(other).getByRole('article')).toHaveCount(0);
    expect(await facts(page)).toEqual(second);
});
