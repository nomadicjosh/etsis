const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
test.use({ timezoneId: 'UTC' });

test('an explicit profile connects owner printable copies to reviewed originals and survives later policy publication', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        if (response.status() >= 500) errors.push(`${response.status()} ${new URL(response.url()).pathname}`);
    });
    const ids = await start(page, '?transcript_calculation=1');
    const before = await facts(page);
    expect(before).toMatchObject({ student_credits: 2, balance_minor: 20000 });
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: /^View unofficial record ·/ }).click();
    await page.getByRole('button', { name: 'Print or download', exact: true }).click();
    await page.getByLabel('Transcript calculation profile', { exact: true }).selectOption(ids.calculation_profile);
    const href = await page.getByRole('link', { name: 'View printable copy', exact: true }).getAttribute('href');
    expect(href).toContain(`calculation_profile_id=${ids.calculation_profile}`);
    const unofficial = await page.request.get(href);
    expect(unofficial.status()).toBe(200);
    expect(unofficial.headers()['cache-control']).toContain('no-store');
    const unofficialHtml = await unofficial.text();
    expect(unofficialHtml).toContain('Fictional repeat policy');
    expect(unofficialHtml).toContain('4.000');
    expect(unofficialHtml).toContain('Repeat not selected');
    expect(await facts(page)).toEqual(before);
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('pending');
    const me = await (await page.request.get('/portal/api/transcript-context/')).json();
    const request = me.transcript_requests[0].id;
    const base = `/sis/transcript-requests/${request}/`;
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="transcripts"]').click();
    await page.getByRole('button', { name: `Open Record ${request.slice(-6)}`, exact: true }).click();
    await page.getByRole('button', { name: 'Review preparation', exact: true }).click();
    await page.getByLabel('Transcript calculation profile', { exact: true }).selectOption(ids.calculation_profile);
    const reviewed = page.getByRole('region', { name: 'Reviewed academic transcript', exact: true });
    await expect(reviewed).toContainText('Fictional repeat policy');
    await expect(reviewed).toContainText('Recorded earned credits');
    await expect(reviewed).toContainText('Earned credit under this profile');
    await expect(reviewed).toContainText('Repeat not selected');
    await page.getByRole('radio', { name: 'Modern · A4', exact: true }).check();
    await expect(page.getByLabel('Transcript calculation profile', { exact: true })).toHaveValue(ids.calculation_profile);
    await page.setViewportSize({ width: 320, height: 900 });
    const scan = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByLabel('I reviewed the academic record and institutional release requirements', { exact: true }).check();
    const preparePath = '**' + base + 'prepare/';
    const prepareAttempts = [];
    await page.route(preparePath, async route => {
        prepareAttempts.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        if (prepareAttempts.length === 1) {
            expect((await route.fetch()).status()).toBe(201);
            return route.abort('failed');
        }
        await route.continue();
    });
    const prepareRequest = page.waitForRequest(request => request.method() === 'POST'
        && new URL(request.url()).pathname === `${base}prepare/`);
    await page.getByRole('button', { name: 'Prepare transcript', exact: true }).click();
    const prepareCommand = JSON.parse(new URLSearchParams((await prepareRequest).postData()).get('_workspace_json'));
    const retryPreparation = page.getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retryPreparation).toBeEnabled();
    await expect(page.getByRole('radio', { name: 'Modern · A4', exact: true })).toBeDisabled();
    await expect(page.getByLabel('Transcript calculation profile', { exact: true })).toBeDisabled();
    await retryPreparation.press('Enter');
    await expect(page.locator('#drawer-title')).toHaveText('Prepared transcript');
    expect(prepareAttempts).toEqual([prepareCommand, prepareCommand]);
    await page.unroute(preparePath);
    const current = await (await page.request.get(`${base}fulfillment/`, { headers: staff })).json();
    const document = current.document.id;
    const documentBase = `${base}documents/${document}/`;
    const pdf = await (await post(page, `${documentBase}pdf/`, {}, staff)).body();
    expect(pdf.subarray(0, 5).toString()).toBe('%PDF-');
    const html = await (await page.request.get(`${documentBase}view/`, { headers: staff })).body();
    expect(html.toString()).toContain('Fictional repeat policy');
    const policyBase = '/sis/transcript-calculations/';
    const published = await (await page.request.get(policyBase, { headers: staff })).json();
    const definition = published.definition.map(profile => ({ ...profile,
        repeat_gpa: 'all_eligible', repeat_credit: 'all_eligible' }));
    const publication = await post(page, `${policyBase}review/`, { version: published.version,
        definition, reason: 'Fictional later transcript rules.' }, staff);
    expect(publication.status()).toBe(200);
    const approval = await publication.json();
    expect((await post(page, `${policyBase}confirm/`, approval, staff)).status()).toBe(201);
    const original = await (await page.request.get(documentBase, { headers: staff })).json();
    expect(original.academic_changed).toBe(false);
    expect(original.snapshot.totals.gpa_milli).toBe(4000);
    expect(original.snapshot.calculation_review.earned_milli).toBe(3000);
    expect(await (await post(page, `${documentBase}pdf/`, {}, staff)).body()).toEqual(pdf);
    expect(await (await page.request.get(`${documentBase}view/`, { headers: staff })).body()).toEqual(html);
    const retained = await post(page, `${base}prepare/`, prepareCommand, staff);
    expect(retained.status()).toBe(201);
    expect((await retained.json()).id).toBe(document);
    const fresh = await post(page, `${base}review/`, { calculation_profile_id: ids.calculation_profile }, staff);
    expect(fresh.status()).toBe(200);
    const snapshot = (await fresh.json()).snapshot;
    expect(snapshot.totals.gpa_milli).toBe(3500);
    expect(snapshot.calculation_review.earned_milli).toBe(6000);
    await page.getByRole('button', { name: 'Record delivery', exact: true }).click();
    await page.getByLabel('Actual delivery time').fill('2026-08-10T17:00');
    await page.getByLabel('Delivery evidence / institutional reference').fill('Fictional separately authorized pickup.');
    await page.getByRole('button', { name: 'Review delivery', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm delivery', exact: true }).click();
    await expect.poll(async () => (await (await page.request.get(`${base}fulfillment/`, { headers: staff })).json()).status)
        .toBe('fulfilled');
    expect(await facts(page)).toMatchObject({ enrollment_id: before.enrollment_id, credit_id: before.credit_id,
        student_credits: 2, balance_minor: 20000, financial_digest: before.financial_digest });
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/transcripts/');
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('fulfilled');
    expect(errors).toEqual([]);
});

test('an explicit pursuit set retains one union and rejects same-GPA ownership drift before delivery', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        if (response.status() >= 500) errors.push(`${response.status()} ${new URL(response.url()).pathname}`);
    });
    const ids = await start(page, '?transcript_pursuit=1');
    const before = await facts(page);
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: /^View unofficial record ·/ }).click();
    await page.getByRole('button', { name: 'Print or download', exact: true }).click();
    await page.getByLabel('Academic work to include', { exact: true }).selectOption(ids.prior_pursuit);
    await page.getByLabel('Additional program pursuit', { exact: true }).selectOption(ids.current_pursuit);
    await page.getByRole('button', { name: 'Add pursuit to this copy', exact: true }).click();
    await expect(page.getByLabel('Academic work to include', { exact: true })).toHaveValue('__selected__');
    await page.getByLabel('Transcript calculation profile', { exact: true }).selectOption(ids.calculation_profile);
    const href = await page.getByRole('link', { name: 'View printable copy', exact: true }).getAttribute('href');
    expect(href).toContain(`assignment_ids[]=${ids.prior_pursuit}`);
    expect(href).toContain(`assignment_ids[]=${ids.current_pursuit}`);
    const printable = await page.request.get(href);
    expect(printable.status()).toBe(200);
    expect(printable.headers()['cache-control']).toContain('no-store');
    const printed = await printable.text();
    expect(printed).toContain('Selected program pursuits');
    expect(printed).toContain('Fictional later program');
    expect(printed).toContain('Original program pursuit');
    expect(printed).toContain('3.500');
    expect(await facts(page)).toEqual(before);
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('pending');
    const request = (await (await page.request.get('/portal/api/transcript-context/')).json()).transcript_requests[0].id;
    const base = `/sis/transcript-requests/${request}/`;
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="transcripts"]').click();
    await page.getByRole('button', { name: `Open Record ${request.slice(-6)}`, exact: true }).click();
    await page.getByRole('button', { name: 'Review preparation', exact: true }).click();
    async function selectGroup() {
        await page.getByLabel('Academic work to include', { exact: true }).selectOption(ids.prior_pursuit);
        await page.getByLabel('I reviewed the academic record and institutional release requirements', { exact: true }).check();
        await page.getByLabel('Additional program pursuit', { exact: true }).selectOption(ids.current_pursuit);
        await page.getByRole('button', { name: 'Add pursuit to this copy', exact: true }).click();
        await expect(page.getByLabel('Academic work to include', { exact: true })).toHaveValue('__selected__');
        await expect(page.getByLabel('I reviewed the academic record and institutional release requirements', { exact: true }))
            .not.toBeChecked();
        await page.getByLabel('Transcript calculation profile', { exact: true }).selectOption(ids.calculation_profile);
    }
    await selectGroup();
    await page.getByRole('radio', { name: 'Modern · A4', exact: true }).check();
    await expect(page.getByLabel('Academic work to include', { exact: true })).toHaveValue('__selected__');
    await page.setViewportSize({ width: 320, height: 900 });
    const scan = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByLabel('I reviewed the academic record and institutional release requirements', { exact: true }).check();
    const preparing = page.waitForRequest(request => request.method() === 'POST'
        && new URL(request.url()).pathname === `${base}prepare/`);
    await page.getByRole('button', { name: 'Prepare transcript', exact: true }).click();
    const command = JSON.parse(new URLSearchParams((await preparing).postData()).get('_workspace_json'));
    expect(command.assignment_ids).toEqual([ids.prior_pursuit, ids.current_pursuit].sort());
    await expect(page.locator('#drawer-title')).toHaveText('Prepared transcript');
    const document = (await (await page.request.get(`${base}fulfillment/`, { headers: staff })).json()).document.id;
    const originalBase = `${base}documents/${document}/`;
    const original = await (await page.request.get(originalBase, { headers: staff })).json();
    expect(original.snapshot.credits).toHaveLength(3);
    expect(original.snapshot.programs).toHaveLength(2);
    expect(original.snapshot.totals).toMatchObject({ completed_milli: 9000, gpa_milli: 3500 });
    expect(original.snapshot.calculation_review.earned_milli).toBe(6000);
    const html = await (await page.request.get(`${originalBase}view/`, { headers: staff })).body();
    const pdf = await (await post(page, `${originalBase}pdf/`, {}, staff)).body();
    const planned = await (await post(page, `${originalBase}delivery-review/`, {
        version: 1, delivered_at: '2026-08-10T17:00:00Z', evidence: 'Fictional original grouped pickup.',
    }, staff)).json();
    const attribution = `/sis/students/${ids.student}/academic-work-pursuits/${ids.prior_credit}/`;
    const correction = await post(page, `${attribution}review/`, { assignment_id: ids.current_pursuit,
        action: 'correct_attribution', reason: 'Fictional corrected ownership within the selected set.' }, staff);
    expect(correction.status()).toBe(200);
    expect((await post(page, `${attribution}commit/`, { review_token: (await correction.json()).review_token }, staff)).status())
        .toBe(200);
    expect((await post(page, `${originalBase}deliver/`, { version: planned.delivery.version,
        delivered_at: planned.delivery.delivered_at, evidence: planned.delivery.evidence,
        operation_id: planned.operation_id, review_token: planned.review_token }, staff)).status()).toBe(409);
    expect((await post(page, `${base}prepare/`, { ...command, assignment_ids: [ids.prior_pursuit] }, staff)).status()).toBe(409);
    expect((await post(page, `${base}prepare/`, { ...command, assignment_ids: [...command.assignment_ids].reverse() }, staff)).status())
        .toBe(201);
    expect(await (await page.request.get(`${originalBase}view/`, { headers: staff })).body()).toEqual(html);
    expect(await (await post(page, `${originalBase}pdf/`, {}, staff)).body()).toEqual(pdf);
    await page.getByRole('button', { name: 'Back to transcript request', exact: true }).click();
    await page.getByRole('button', { name: 'Review new revision', exact: true }).click();
    await selectGroup();
    await page.getByLabel('I reviewed the academic record and institutional release requirements', { exact: true }).check();
    await page.getByRole('button', { name: 'Prepare transcript', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Prepared transcript');
    const newest = (await (await page.request.get(`${base}fulfillment/`, { headers: staff })).json()).document.id;
    expect(newest).not.toBe(document);
    expect(command.operation_id).toBe(document);
    await page.goto('/admin/workspace/transcripts/');
    await page.getByRole('button', { name: `Open Record ${request.slice(-6)}`, exact: true }).click();
    const drawer = page.locator('#drawer-body');
    await drawer.getByRole('button', { name: 'Find saved transcript preparation', exact: true }).press('Enter');
    const reference = drawer.getByLabel('Preparation reference', { exact: true });
    const find = drawer.getByRole('button', { name: 'Check preparation reference', exact: true });
    await expect(reference).toBeFocused();
    await reference.fill(request);
    await find.press('Enter');
    await expect(drawer).toContainText('The preparation could not be verified for this request.');
    await reference.fill(document.toLowerCase());
    const originalRead = page.waitForResponse(response => response.url().endsWith(originalBase));
    await find.press('Enter');
    const originalResponse = await originalRead;
    expect(originalResponse.status()).toBe(200);
    expect(originalResponse.headers()['cache-control']).toContain('no-store');
    await expect(drawer).toContainText('Earlier document');
    await expect(drawer).toContainText(document);
    await expect(drawer.getByRole('button', { name: 'Record delivery', exact: true })).toHaveCount(0);
    expect(await (await page.request.get(`${originalBase}view/`, { headers: staff })).body()).toEqual(html);
    await drawer.getByRole('button', { name: 'Back to transcript request', exact: true }).press('Enter');
    await drawer.getByRole('button', { name: 'Review transcript', exact: true }).press('Enter');
    await expect(drawer).toContainText(newest);
    await page.getByRole('button', { name: 'Record delivery', exact: true }).click();
    await page.getByLabel('Actual delivery time').fill('2026-08-10T17:00');
    await page.getByLabel('Delivery evidence / institutional reference').fill('Fictional fresh grouped pickup.');
    await page.getByRole('button', { name: 'Review delivery', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm delivery', exact: true }).click();
    await expect.poll(async () => (await (await page.request.get(`${base}fulfillment/`, { headers: staff })).json()).status)
        .toBe('fulfilled');
    expect(await facts(page)).toMatchObject({ student_credits: 3, balance_minor: 30000,
        enrollment_id: before.enrollment_id, credit_id: before.credit_id, financial_digest: before.financial_digest });
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/transcripts/');
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('fulfilled');
    expect(errors).toEqual([]);
});

test('a closed-pursuit copy uses original ownership and a later correction requires fresh preparation', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        if (response.status() >= 500) errors.push(`${response.status()} ${new URL(response.url()).pathname}`);
    });
    const ids = await start(page, '?transcript_pursuit=1');
    const before = await facts(page);
    expect(before).toMatchObject({ student_credits: 3, balance_minor: 30000 });
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: /^View unofficial record ·/ }).click();
    await page.getByRole('button', { name: 'Print or download', exact: true }).click();
    await page.getByLabel('Academic work to include', { exact: true }).selectOption(ids.prior_pursuit);
    await expect(page.getByLabel('Academic work to include', { exact: true })).toHaveValue(ids.prior_pursuit);
    await page.getByLabel('Transcript calculation profile', { exact: true }).selectOption(ids.calculation_profile);
    const href = await page.getByRole('link', { name: 'View printable copy', exact: true }).getAttribute('href');
    expect(href).toContain(`assignment_ids[]=${ids.prior_pursuit}`);
    const copy = await page.request.get(href);
    expect(copy.status()).toBe(200);
    expect(copy.headers()['cache-control']).toContain('no-store');
    const printed = await copy.text();
    expect(printed).toContain('Selected program pursuit at preparation');
    expect(printed).toContain('The selected program pursuit was closed');
    expect(printed).toContain('4.000');
    expect(printed).not.toContain('Fictional later program');
    expect(await facts(page)).toEqual(before);
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('pending');
    const request = (await (await page.request.get('/portal/api/transcript-context/')).json()).transcript_requests[0].id;
    const base = `/sis/transcript-requests/${request}/`;
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="transcripts"]').click();
    await page.getByRole('button', { name: `Open Record ${request.slice(-6)}`, exact: true }).click();
    await page.getByRole('button', { name: 'Review preparation', exact: true }).click();
    await page.getByLabel('I reviewed the academic record and institutional release requirements', { exact: true }).check();
    await page.getByLabel('Academic work to include', { exact: true }).selectOption(ids.prior_pursuit);
    await expect(page.getByLabel('I reviewed the academic record and institutional release requirements', { exact: true }))
        .not.toBeChecked();
    await expect(page.getByLabel('Transcript calculation profile', { exact: true })).toHaveValue('');
    await page.getByLabel('Transcript calculation profile', { exact: true }).selectOption(ids.calculation_profile);
    const region = page.getByRole('region', { name: 'Reviewed academic transcript', exact: true });
    await expect(region).toContainText('This copy contains only academic work attributed');
    await expect(region).not.toContainText('Fictional later program');
    await page.setViewportSize({ width: 320, height: 900 });
    const scan = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByLabel('I reviewed the academic record and institutional release requirements', { exact: true }).check();
    const preparing = page.waitForRequest(request => request.method() === 'POST'
        && new URL(request.url()).pathname === `${base}prepare/`);
    await page.getByRole('button', { name: 'Prepare transcript', exact: true }).click();
    const command = JSON.parse(new URLSearchParams((await preparing).postData()).get('_workspace_json'));
    await expect(page.locator('#drawer-title')).toHaveText('Prepared transcript');
    const document = (await (await page.request.get(`${base}fulfillment/`, { headers: staff })).json()).document.id;
    const originalBase = `${base}documents/${document}/`;
    const html = await (await page.request.get(`${originalBase}view/`, { headers: staff })).body();
    const pdf = await (await post(page, `${originalBase}pdf/`, {}, staff)).body();
    const delivery = await post(page, `${originalBase}delivery-review/`, {
        version: 1, delivered_at: '2026-08-10T17:00:00Z', evidence: 'Fictional original pickup review.',
    }, staff);
    expect(delivery.status()).toBe(200);
    const planned = await delivery.json();
    const attribution = `/sis/students/${ids.student}/academic-work-pursuits/${ids.prior_credit}/`;
    const correction = await post(page, `${attribution}review/`, { assignment_id: ids.current_pursuit,
        action: 'correct_attribution', reason: 'Fictional corrected original pursuit evidence.' }, staff);
    expect(correction.status()).toBe(200);
    expect((await post(page, `${attribution}commit/`, { review_token: (await correction.json()).review_token }, staff)).status())
        .toBe(200);
    expect((await post(page, `${originalBase}deliver/`, { version: planned.delivery.version,
        delivered_at: planned.delivery.delivered_at, evidence: planned.delivery.evidence,
        operation_id: planned.operation_id, review_token: planned.review_token }, staff)).status()).toBe(409);
    expect((await (await page.request.get(originalBase, { headers: staff })).json()).academic_changed).toBe(true);
    expect(await (await page.request.get(`${originalBase}view/`, { headers: staff })).body()).toEqual(html);
    expect(await (await post(page, `${originalBase}pdf/`, {}, staff)).body()).toEqual(pdf);
    expect((await post(page, `${base}prepare/`, command, staff)).status()).toBe(201);
    await page.getByRole('button', { name: 'Back to transcript request', exact: true }).click();
    await page.getByRole('button', { name: 'Review new revision', exact: true }).click();
    await page.getByLabel('Academic work to include', { exact: true }).selectOption(ids.prior_pursuit);
    await page.getByLabel('Transcript calculation profile', { exact: true }).selectOption(ids.calculation_profile);
    await expect(page.getByRole('region', { name: 'Reviewed academic transcript', exact: true })).toContainText('3.000');
    await page.getByLabel('I reviewed the academic record and institutional release requirements', { exact: true }).check();
    await page.getByRole('button', { name: 'Prepare transcript', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Prepared transcript');
    await page.getByRole('button', { name: 'Record delivery', exact: true }).click();
    await page.getByLabel('Actual delivery time').fill('2026-08-10T17:00');
    await page.getByLabel('Delivery evidence / institutional reference').fill('Fictional separately reviewed pickup.');
    await page.getByRole('button', { name: 'Review delivery', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm delivery', exact: true }).click();
    await expect.poll(async () => (await (await page.request.get(`${base}fulfillment/`, { headers: staff })).json()).status)
        .toBe('fulfilled');
    expect(await facts(page)).toMatchObject({ student_credits: 3, balance_minor: 30000,
        financial_digest: before.financial_digest });
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/transcripts/');
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('fulfilled');
    expect(errors).toEqual([]);
});

const policyPayload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const policyKeys = ['operation_id', 'version', 'definition', 'reason', 'revision', 'review_token'];
async function policyJson(page, path, input = undefined, status = 200, headers = staff) {
    const response = input === undefined ? await page.request.get(path, { headers }) : await post(page, path, input, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function policyOffice(page) {
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await openPolicy(office); return office;
}
async function openPolicy(office) {
    await office.goto('/admin/'); await office.locator('.workspace-nav-link[data-workspace="transcripts"]').click();
    await office.getByRole('button', { name: 'Transcript calculation policies', exact: true }).click();
    await expect(office.getByLabel('Profile name', { exact: true })).toBeVisible();
}
async function publicationReview(office, label, reason) {
    await office.getByLabel('Profile name', { exact: true }).fill(label);
    await office.getByLabel('Reason for this publication', { exact: true }).fill(reason);
    await office.getByRole('button', { name: 'Review calculation publication', exact: true }).click();
    await office.getByLabel('I reviewed the complete proposed policy and its changes.', { exact: true }).check();
}
async function publishPolicy(office, change, reason) {
    const current = await policyJson(office, '/sis/transcript-calculations/');
    const review = await policyJson(office, '/sis/transcript-calculations/review/', { version: current.version, definition: current.definition.map(change), reason });
    const original = Object.fromEntries(policyKeys.map(key => [key, review[key]]));
    return { original, receipt: await policyJson(office, '/sis/transcript-calculations/confirm/', original, 201) };
}

test('check a lost calculation publication and reopen its reference after closing the tab', async ({ page }) => {
    test.setTimeout(180000);
    await start(page, '?transcript_calculation=1');
    const office = await policyOffice(page);
    await publicationReview(office, 'Fictional saved calculation', 'Fictional private publication reason.');
    let reference, confirmations = 0;
    await office.route('**/transcript-calculations/confirm/', async route => {
        confirmations++;
        reference = policyPayload(route.request()).operation_id;
        expect((await route.fetch()).status()).toBe(201);
        return route.abort('failed');
    });
    await office.getByRole('button', { name: 'Publish calculation policy', exact: true }).click();
    const check = office.getByRole('button', { name: 'Check saved calculation publication', exact: true });
    await expect(check).toBeEnabled();
    await publishPolicy(office, profile => ({ ...profile, label: 'Fictional current calculation', active: false }),
        'Fictional later decision.');
    const after = await facts(page);
    await check.press('Enter');
    await expect(office.getByRole('heading', { name: 'Saved calculation publication', exact: true })).toBeFocused();
    await expect(office.locator('#drawer-body')).toContainText('Fictional saved calculation');
    await expect(office.locator('#drawer-body')).toContainText('Fictional current calculation');
    await expect(office.locator('#drawer-body')).not.toContainText('private publication reason');
    expect(confirmations).toBe(1);
    await office.close();

    const reopened = await policyOffice(page);
    const draft = reopened.getByLabel('Reason for this publication', { exact: true });
    await draft.fill('Fictional unsent draft.');
    await reopened.getByRole('button', { name: 'Find a saved calculation publication', exact: true }).click();
    const referenceInput = reopened.getByLabel('Original publication reference', { exact: true });
    await expect(referenceInput).toBeFocused();
    await referenceInput.fill(reference);
    await referenceInput.press('Enter');
    await expect(reopened.getByRole('heading', { name: 'Saved calculation publication', exact: true })).toBeFocused();
    await expect(reopened.locator('#drawer-body')).toContainText('Fictional saved calculation');
    const scan = await new AxeBuilder({ page: reopened }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    await reopened.getByRole('button', { name: 'Return to calculation policy setup', exact: true }).click();
    await expect(draft).toHaveValue('Fictional unsent draft.');
    const path = '/sis/transcript-calculations/receipt/';
    const receipt = await policyJson(reopened, path, { publication_id: reference });
    expect(receipt.definition[0].label).toBe('Fictional saved calculation');
    expect(receipt.current.definition[0].label).toBe('Fictional current calculation');
    expect((await post(reopened, path, { publication_id: reference }, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    await page.request.post('/fixture/transcript-calculation-authority/');
    expect((await post(reopened, path, { publication_id: reference }, staff)).status()).toBe(403);
    expect(await facts(page)).toEqual(after);
});

test('original calculation publication recovery preserves a later retired policy and already prepared original transcript bytes', async ({ page }) => {
    test.setTimeout(180000);
    const ids = await start(page, '?transcript_calculation=1'), before = await facts(page);
    await page.goto('/portal/student/transcripts/'); await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('pending');
    const request = (await (await page.request.get('/portal/api/transcript-context/')).json()).transcript_requests[0].id;
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await office.goto('/admin/');
    await office.locator('.workspace-nav-link[data-workspace="transcripts"]').click();
    await office.getByRole('button', { name: `Open Record ${request.slice(-6)}`, exact: true }).click();
    await office.getByRole('button', { name: 'Review preparation', exact: true }).click();
    await office.getByLabel('Transcript calculation profile', { exact: true }).selectOption(ids.calculation_profile);
    await office.getByLabel('I reviewed the academic record and institutional release requirements', { exact: true }).check();
    await office.getByRole('button', { name: 'Prepare transcript', exact: true }).click(); await expect(office.locator('#drawer-title')).toHaveText('Prepared transcript');
    const requestBase = `/sis/transcript-requests/${request}/`, current = await policyJson(office, requestBase + 'fulfillment/');
    const documentBase = requestBase + `documents/${current.document.id}/`;
    const html = await (await office.request.get(documentBase + 'view/', { headers: staff })).body();
    const pdf = await (await post(office, documentBase + 'pdf/', {}, staff)).body();
    expect(pdf.subarray(0, 5).toString()).toBe('%PDF-');
    await openPolicy(office); await publicationReview(office, 'Fictional first recovery publication', '  Fictional independently approved repeat rules.  ');
    let original, receipt, attempts = 0, failCurrent = true;
    await office.route('**/transcript-calculations/confirm/', async route => {
        const command = policyPayload(route.request());
        if (++attempts === 1) { original = command; const response = await route.fetch(); expect(response.status()).toBe(201); receipt = await response.json(); return route.abort('failed'); }
        expect(command).toEqual(original); await route.continue();
    });
    await office.getByRole('button', { name: 'Publish calculation policy', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    const later = await publishPolicy(office, profile => ({ ...profile, label: 'Fictional later retired calculation', active: false,
        repeat_credit: 'all_eligible', repeat_gpa: 'all_eligible' }), 'Fictional later reviewed retirement.'); const afterLater = await facts(page);
    await office.route('**/transcript-calculations/editor/', async route => {
        if (failCurrent) { failCurrent = false; return route.fulfill({ status: 503, json: { error: 'Fictional interrupted current policy.' } }); }
        await route.continue();
    });
    await office.keyboard.press('Escape'); await office.getByRole('button', { name: 'Close record', exact: true }).click(); await expect(retry).toBeVisible();
    await retry.press('Enter'); await office.getByRole('button', { name: 'Show original calculation publication receipt', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText(`Publication ${receipt.version} confirms the original proposal.`);
    await office.getByRole('button', { name: 'Read current calculation policy', exact: true }).click();
    await expect(office.getByLabel('Profile name', { exact: true })).toHaveValue('Fictional later retired calculation');
    await expect(office.getByLabel('Available for new transcript reviews', { exact: true })).not.toBeChecked();
    await expect(office.getByLabel('Reason for this publication', { exact: true })).toHaveValue(''); expect(attempts).toBe(2);
    expect(await policyJson(office, '/sis/transcript-calculations/confirm/', original, 201)).toEqual(receipt);
    expect(await policyJson(office, '/sis/transcript-calculations/confirm/', later.original, 201)).toEqual(later.receipt); expect(await facts(page)).toEqual(afterLater);
    expect(await (await office.request.get(documentBase + 'view/', { headers: staff })).body()).toEqual(html);
    expect(await (await post(office, documentBase + 'pdf/', {}, staff)).body()).toEqual(pdf);
    const retained = await policyJson(office, documentBase);
    expect(retained.academic_changed).toBe(false); expect(retained.snapshot.totals.gpa_milli).toBe(4000);
    expect(retained.snapshot.calculation_review.earned_milli).toBe(3000);
    expect(await facts(page)).toMatchObject({ persons: before.persons, students: before.students, student_credits: before.student_credits,
        balance_minor: before.balance_minor, financial_digest: before.financial_digest });
    expect((await page.request.get('/sis/transcript-calculations/editor/')).status()).toBe(403);
    expect((await post(office, '/sis/transcript-calculations/confirm/', original, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await office.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('stale calculation policy review retains the selected real level while original retry denial retires an earlier accepted lookup', async ({ page }) => {
    test.setTimeout(180000);
    const ids = await start(page, '?transcript_calculation=1'), before = await facts(page), office = await policyOffice(page);
    const rawReason = '  Fictional private full-policy evidence.  ', rawLabel = '  Fictional retained draft label  ';
    await office.getByLabel('Profile name', { exact: true }).fill(rawLabel); await office.getByLabel('Reason for this publication', { exact: true }).fill(rawReason);
    await office.getByLabel('Search academic levels', { exact: true }).fill('  FICT.CALC  '); let lookups = 0, query;
    await office.route('**/transcript-calculations/levels/**', async route => {
        if (++lookups === 1) { query = new URL(route.request().url()).search; return route.fulfill({ status: 503, json: { error: 'Fictional interrupted current level choices.' } }); }
        expect(new URL(route.request().url()).search).toBe(query); await route.continue();
    });
    await office.getByRole('button', { name: 'Find levels', exact: true }).click(); await office.getByRole('button', { name: 'Retry academic-level lookup', exact: true }).click();
    await office.getByLabel('FICT.CALC · Fictional calculation level', { exact: true }).check(); expect(lookups).toBe(2); await office.unroute('**/transcript-calculations/levels/**');
    let release, arrived, heldReads = 0; const gate = new Promise(resolve => { release = resolve; }), held = new Promise(resolve => { arrived = resolve; });
    await office.route('**/transcript-calculations/levels/**', async route => {
        if (++heldReads !== 1) return route.continue();
        const response = await route.fetch(); expect(response.status()).toBe(200); arrived(); await gate; await route.fulfill({ response });
    });
    await office.getByLabel('Search academic levels', { exact: true }).fill('Fictional missing reference'); await office.getByRole('button', { name: 'Find levels', exact: true }).click(); await held;
    await office.getByRole('button', { name: 'Review calculation publication', exact: true }).click();
    await office.getByLabel('I reviewed the complete proposed policy and its changes.', { exact: true }).check();
    await publishPolicy(office, profile => ({ ...profile, label: 'Fictional intervening publication', repeat_gpa: 'all_eligible' }), 'Fictional intervening institutional decision.');
    const intervening = await facts(page); await office.getByRole('button', { name: 'Publish calculation policy', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Publish calculation policy', exact: true })).toBeDisabled(); expect(await facts(page)).toEqual(intervening);
    await office.getByRole('button', { name: 'Reload published version and keep draft', exact: true }).click();
    await expect(office.getByLabel('Profile name', { exact: true })).toHaveValue(rawLabel); await expect(office.getByLabel('Reason for this publication', { exact: true })).toHaveValue(rawReason);
    await expect(office.getByRole('group', { name: 'Selected academic levels', exact: true })).toContainText('FICT.CALC');
    await office.getByRole('button', { name: 'Review calculation publication', exact: true }).click();
    const consent = office.getByLabel('I reviewed the complete proposed policy and its changes.', { exact: true }); await expect(consent).not.toBeChecked(); await consent.check();
    let original, receipt;
    await office.route('**/transcript-calculations/confirm/', async route => {
        original = policyPayload(route.request()); const response = await route.fetch(); expect(response.status()).toBe(201); receipt = await response.json(); await route.abort('failed');
    }, { times: 1 });
    await office.getByRole('button', { name: 'Publish calculation policy', exact: true }).click(); await expect(office.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    const after = await facts(page); await page.request.post('/fixture/transcript-calculation-authority/'); await office.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    const retired = office.waitForResponse(response => new URL(response.url()).pathname.endsWith('/transcript-calculations/levels/') && response.status() === 200); release(); await retired; await office.waitForLoadState('networkidle'); await office.unroute('**/transcript-calculations/levels/**');
    await expect(office.locator('#drawer-body input, #drawer-body select, #drawer-body textarea')).toHaveCount(0); await expect(office.locator('#drawer-body')).not.toContainText('private full-policy evidence');
    expect(await facts(page)).toEqual(after); await page.request.post('/fixture/transcript-calculation-authority/?restore=1');
    expect(await policyJson(office, '/sis/transcript-calculations/confirm/', original, 201)).toEqual(receipt);
    const current = await policyJson(office, '/sis/transcript-calculations/'); expect(current.definition[0].levels).toEqual([ids.calculation_level]); expect(await facts(page)).toEqual(after);
    await openPolicy(office); await expect(office.getByLabel('Reason for this publication', { exact: true })).toHaveValue('');
    expect(await facts(page)).toMatchObject({ persons: before.persons, students: before.students, student_credits: before.student_credits,
        balance_minor: before.balance_minor, financial_digest: before.financial_digest });
});
