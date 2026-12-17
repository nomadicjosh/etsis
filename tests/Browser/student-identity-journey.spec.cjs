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
    state.finish = async (count = 2) => { expect(state.attempts).toBe(count); await page.unroute(pattern); };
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
        if (interrupted === 'check') {
            await panel(page).getByRole('button', { name: 'Check saved change', exact: true }).press('Enter');
        } else await retry.click();
        await expect(retry).toHaveCount(0);
        await state.finish(interrupted === 'check' ? 1 : 2);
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
    const request = (await json(page, '/portal/api/transcript-context/')).transcript_requests[0].id;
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
    const correction = await save(office, 'Fictional Corrected', 'check');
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
    const profile = `/sis/ui/people/${ids.person}/profile/`;
    const version = (await json(office, profile, undefined, staff)).version;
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
    expect((await post(office, profile + 'receipt/', { version }, staff)).status()).toBe(403);
    await page.request.post('/fixture/identity-account-authority/?restore=1');
    await officeView(other, 'Fictional First Browser Student');
    await edit(other, 'Fictional Second', 'Fictional fresh authorized second correction.');
    await save(other, 'Fictional Second', true);
    const second = await facts(page);
    await officeView(office, 'Fictional Second Browser Student');
    await edit(office, 'Fictional unsaved draft', 'Fictional unfinished reason.');
    const lookup = panel(office).getByLabel('Person profile revision', { exact: true });
    await lookup.locator('xpath=ancestor::details').locator('summary').click();
    await lookup.fill(String(version)); await lookup.press('Enter');
    await expect(panel(office)).toContainText('This is the original change.');
    await expect(field(office, 'Given name')).toHaveValue('Fictional unsaved draft');
    const receipt = await json(office, profile + 'receipt/', { version, submission: original }, staff);
    expect(Object.keys(receipt.receipt).sort()).toEqual(['area', 'person_id', 'recorded_at', 'version']);
    expect((await post(page, profile + 'receipt/', { version })).status()).toBe(403);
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

test('staff recover a directory-only correction and reopen its receipt without changing the student account', async ({ page }) => {
    const ids = await start(page, '?identity=1');
    await register(page);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    const open = async () => {
        await office.goto('/admin/workspace/people/');
        await office.locator('#directory-search').fill('Fictional');
        await office.locator('#directory-search').press('Enter');
        await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
        await office.getByRole('button', { name: 'Edit person profile', exact: true }).click();
    };
    const base = `/sis/ui/people/${ids.person}/`;
    const account = await json(office, base + 'account/', undefined, staff);
    const before = await facts(page);
    await open();
    const choice = office.getByLabel('Restrict public directory disclosure', { exact: true });
    await expect(choice).toBeVisible();
    const initial = await choice.isChecked();
    await choice.setChecked(!initial);
    await office.getByRole('textbox', { name: 'Reason for profile correction', exact: true }).fill('Fictional reviewed directory setting.');
    const lost = await lose(office, '**/profile/');
    await office.getByRole('button', { name: 'Save person profile', exact: true }).click();
    const check = office.getByRole('button', { name: 'Check saved change', exact: true });
    await expect(check).toBeEnabled();
    await expect(choice).toBeDisabled();
    const accepted = await facts(page);
    expect(accepted.history_digest).not.toBe(before.history_digest);
    expect(accepted).toEqual({ ...before, events: before.events + 1, history_digest: accepted.history_digest });
    const revision = await office.getByText(/^Revision to check/).innerText();
    await check.click();
    await expect(office.getByRole('button', { name: 'Edit person profile', exact: true })).toBeVisible();
    await lost.finish(1);
    await open();
    await expect(choice).toBeChecked({ checked: !initial });
    await office.locator('summary').filter({ hasText: 'Find my saved change' }).click();
    const input = office.getByLabel('Person profile revision', { exact: true });
    await input.fill(revision.match(/\d+$/)[0]);
    await input.press('Enter');
    await expect(office.locator('#drawer-body')).toContainText('This is the original change.');
    expect((await json(office, base + 'account/', undefined, staff)).version).toBe(account.version);
    expect(await facts(page)).toEqual(accepted);
});

test('a generated ID survives an interrupted response and a later manual change with leading zeros', async ({ page }) => {
    test.setTimeout(120000);
    const { recordAction } = require('./support/workspace-actions.cjs');
    const ids = await start(page, '?identity=1');
    await register(page);
    const original = await facts(page);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    const path = `/sis/persons/${ids.person}/institutional-id/`;
    const open = async () => {
        await office.goto('/admin/workspace/people/');
        await office.locator('#directory-search').fill('Fictional');
        await office.locator('#directory-search').press('Enter');
        await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
        await recordAction(office, 'Change institutional ID');
    };
    await open();
    const code = office.getByRole('textbox', { name: 'Institutional ID', exact: true });
    const reason = office.getByRole('textbox', { name: 'Reason for ID correction', exact: true });
    const generate = office.getByRole('checkbox', { name: 'Generate a new institutional ID', exact: true });
    const saveId = office.getByRole('button', { name: 'Save ID', exact: true });
    const initial = await code.inputValue();
    await code.fill('');
    await reason.fill('Fictional verified request for a replacement identifier.');
    await saveId.click();
    await expect(code).toBeFocused();
    await generate.check();
    await expect(code).toBeDisabled();
    const lost = await lose(office, '**/institutional-id/');
    await saveId.click();
    const check = office.getByRole('button', { name: 'Check saved change', exact: true });
    await expect(check).toBeEnabled();
    await expect(generate).toBeDisabled();
    await expect(reason).toBeDisabled();
    const accepted = await facts(page);
    await check.press('Enter');
    await expect(office.getByRole('button', { name: 'Edit person profile', exact: true })).toBeVisible();
    await lost.finish(1);
    expect(await facts(page)).toEqual(accepted);
    const generated = (await json(page, '/portal/api/me/')).person;
    expect(generated.id).toBe(ids.person);
    expect(generated.institutional_id).not.toBe(initial);
    expect(lost.command.institutional_id).toBeNull();
    const version = lost.command.identity_version + 1;
    await open();
    await expect(code).toHaveValue(generated.institutional_id);
    await code.fill('00008172');
    await reason.fill('Fictional verified manual replacement.');
    await saveId.click();
    await expect(office.locator('#drawer-body')).toContainText('00008172');
    await open();
    await reason.fill('Fictional pending review.');
    const input = office.getByLabel('Institutional ID revision', { exact: true });
    await input.locator('xpath=ancestor::details').locator('summary').click();
    await input.fill(String(version));
    await input.press('Enter');
    await expect(office.locator('#drawer-body')).toContainText('This is the original change.');
    await expect(code).toHaveValue('00008172');
    await expect(reason).toHaveValue('Fictional pending review.');
    const proof = { version, submission: lost.command };
    const receipt = await json(office, path + 'receipt/', proof, staff);
    expect(Object.keys(receipt.receipt).sort()).toEqual(['area', 'person_id', 'recorded_at', 'version']);
    expect((await post(page, path + 'receipt/', proof)).status()).toBe(403);
    expect((await post(office, path + 'receipt/', proof, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    await page.request.post('/fixture/profile-authority/');
    expect((await post(office, path + 'receipt/', proof, staff)).status()).toBe(403);
    await input.press('Enter');
    await expect(reason).toHaveCount(0);
    await expect(office.locator('#drawer-body')).not.toContainText('Fictional pending review.');
    expect((await json(page, '/portal/api/me/')).person.institutional_id).toBe('00008172');
    expect(await facts(page)).toMatchObject({ persons: original.persons, students: original.students,
        enrollment_id: original.enrollment_id, credit_id: original.credit_id, financial_digest: original.financial_digest });
});

test('institutional identity links show the current student notice and clear it on account authority loss', async ({ page }) => {
    const ids = await start(page, '?identity=1&identity_links=1');
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice', exact: true });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const before = await facts(page);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    await office.goto('/admin/workspace/people/');
    await office.locator('#directory-search').fill('Fictional');
    await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    const body = office.locator('#drawer-body');
    const privacy = body.getByRole('region', { name: 'Student directory privacy' });
    await expect(privacy).toContainText('FERPA directory restriction recorded');
    const { recordAction } = require('./support/workspace-actions.cjs');
    const notice = office.waitForResponse(response => response.url().endsWith(
        `/sis/students/${ids.student}/directory-privacy/?person_id=${ids.person}`));
    await recordAction(office, 'Institutional identity links');
    await expect(body.getByRole('article', { name: 'Google Workspace' })).toBeVisible();
    expect((await notice).status()).toBe(200);
    await expect(privacy).toContainText('FERPA directory restriction recorded');
    await page.request.post('/fixture/identity-account-authority/');
    await body.getByRole('button', { name: 'Refresh identity links' }).press('Enter');
    await expect(body).toContainText('Access is no longer available');
    await expect(privacy).toHaveCount(0);
    await expect(body).not.toContainText('Fictional Browser Student');
    await expect(body.getByRole('article')).toHaveCount(0);
    expect(await facts(page)).toEqual(before);
});
