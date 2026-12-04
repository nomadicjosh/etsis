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
    const me = await (await page.request.get('/portal/api/me/')).json();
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
    const prepareRequest = page.waitForRequest(request => request.method() === 'POST'
        && new URL(request.url()).pathname === `${base}prepare/`);
    await page.getByRole('button', { name: 'Prepare transcript', exact: true }).click();
    const prepareCommand = JSON.parse(new URLSearchParams((await prepareRequest).postData()).get('_workspace_json'));
    await expect(page.locator('#drawer-title')).toHaveText('Prepared transcript');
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
    const request = (await (await page.request.get('/portal/api/me/')).json()).transcript_requests[0].id;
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
    const request = (await (await page.request.get('/portal/api/me/')).json()).transcript_requests[0].id;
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
