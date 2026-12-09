const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const PDF = '%PDF-1.4\nFictional admissions evidence only.\n%%EOF';
const casework = page => page.getByRole('region', { name: 'Application checklist and follow-up', exact: true });
const files = page => page.getByRole('region', { name: 'Application documents', exact: true });
async function json(page, path, data, headers = {}, expected = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } })
        : await post(page, path, data, headers);
    expect(response.status()).toBe(expected); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function officeView(page) {
    await page.setExtraHTTPHeaders(staff); await page.goto('/admin/workspace/applications/');
    await page.locator('#directory-search').fill('Fictional'); await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional original evidence journey answers.');
}
async function setup(page) {
    const ids = await start(page, '?applicant=1&admission_evidence=1');
    await page.goto('/portal/apply/');
    await page.getByLabel('Choose your academic program').selectOption(ids.program);
    await page.getByLabel('When would you like to begin?').selectOption(ids.term);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await page.getByRole('textbox', { name: 'Your study plans', exact: true }).fill('Fictional original evidence journey answers.');
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('Submitted');
    const application = (await json(page, '/portal/api/applications/')).items[0].id;
    const office = await page.context().newPage(); await officeView(office);
    return { ids, application, office, baseline: await facts(page) };
}
async function checklist(office, status = 'received') {
    await office.getByRole('button', { name: 'Checklist & follow-up', exact: true }).click();
    await casework(office).getByRole('button', { name: 'Add item', exact: true }).click();
    await casework(office).getByLabel('Item', { exact: true }).fill('Fictional required record');
    await casework(office).getByLabel('Instructions', { exact: true }).fill('Fictional public delivery instructions.');
    await casework(office).getByLabel('Progress', { exact: true }).selectOption(status);
    await casework(office).getByText('Routing & next steps', { exact: true }).click();
    await casework(office).getByLabel('Private staff notes', { exact: true }).fill('Fictional restricted review note.');
    const [saved] = await Promise.all([office.waitForResponse(r => r.url().endsWith('/casework/') && r.request().method() === 'POST'),
        casework(office).getByRole('button', { name: 'Save casework', exact: true }).click()]);
    expect(saved.status()).toBe(200);
    await expect(casework(office)).toContainText('1 needed items total');
}
async function completeChecklist(office) {
    await officeView(office); await office.getByRole('button', { name: 'Checklist & follow-up', exact: true }).click();
    await casework(office).locator('details > summary').filter({ hasText: 'Fictional required record' }).click();
    await casework(office).getByLabel('Progress', { exact: true }).selectOption('complete');
    await casework(office).getByRole('button', { name: 'Save casework', exact: true }).click();
    await expect(casework(office)).toContainText('The saved checklist is ready');
}
async function upload(page, name, internal = false, blocked = false, interrupted = false) {
    const pattern = '**/portal/api/applications/*/documents/';
    const guidance = page.getByRole('region', { name: 'Application next steps', exact: true });
    const fromGuidance = guidance.getByRole('button', { name: 'Open this application’s documents', exact: true });
    if (interrupted) {
        await page.getByRole('button', { name: /^Next steps for / }).click();
        await page.route(pattern, route => route.fulfill({ status: 503, json: { error: 'Fictional withheld read detail' } }), { times: 1 });
        await fromGuidance.press('Enter');
        await expect(files(page).getByRole('alert')).toBeFocused();
        await expect(files(page)).not.toContainText('Fictional withheld read detail');
        await files(page).getByRole('button', { name: 'Retry document list', exact: true }).press('Enter');
    } else if (!await files(page).isVisible()) {
        await page.getByRole('button', { name: internal ? 'Documents' : /^Documents for /, exact: internal }).click();
    }
    const input = files(page).getByLabel('Choose a document', { exact: true });
    await input.setInputFiles({ name, mimeType: 'application/pdf',
        buffer: Buffer.from(PDF + (blocked ? '\nFictional refused scan fixture.' : '')) });
    if (interrupted) {
        await fromGuidance.press('Enter');
        await expect(input).toBeFocused();
        expect(await input.evaluate(control => control.files.length)).toBe(1);
    }
    const uploads = [];
    let failRead = false;
    if (interrupted) await page.route(pattern, async route => {
        const sent = route.request();
        if (sent.method() === 'GET') {
            if (!failRead) return route.continue();
            failRead = false;
            return route.fulfill({ status: 503, json: { error: 'Fictional private inventory diagnostic' } });
        }
        const boundary = sent.headers()['content-type'].match(/boundary=(.+)$/)[1];
        uploads.push(sent.postData().split(boundary).join('[boundary]'));
        const response = await route.fetch();
        expect(response.status()).toBe(201);
        expect(response.headers()['cache-control']).toContain('no-store');
        if (uploads.length === 1) return route.abort('failed');
        failRead = true;
        await route.fulfill({ response });
    });
    await files(page).getByRole('button', { name: 'Upload document', exact: true }).click();
    if (interrupted) {
        await expect(files(page).getByRole('alert').filter({ hasText: 'The upload could not be confirmed.' })).toBeFocused();
        await expect(input).toBeDisabled();
        await expect(files(page).getByRole('button', { name: 'Clear selection', exact: true })).toBeDisabled();
        await files(page).getByRole('button', { name: 'Retry original document upload', exact: true }).press('Enter');
        await expect(files(page).getByRole('alert').filter({ hasText: 'The upload was accepted' })).toBeFocused();
        await expect(files(page)).not.toContainText('Fictional private inventory diagnostic');
        await files(page).getByRole('button', { name: 'Retry document list', exact: true }).press('Enter');
        await expect(files(page).getByText('Document uploaded. Check its safety scan status in the list.', { exact: true })).toBeFocused();
        expect(uploads).toHaveLength(2);
        expect(uploads[1]).toBe(uploads[0]);
        await page.unroute(pattern);
    }
    await expect(files(page).getByRole('article').filter({ hasText: name })).toContainText('Waiting for safety scan');
    await expect(files(page).getByRole('article').filter({ hasText: name })).toHaveCount(1);
    expect(await files(page).getByRole('article').filter({ hasText: name }).getByRole('link', { name: /Download/ }).count()).toBe(0);
    const scan = await page.request.post('/fixture/admission-evidence-worker/'); expect(scan.status()).toBe(200);
    expect(await scan.json()).toMatchObject(blocked ? { examined: 1, ready: 0, rejected: 1 } : { examined: 1, ready: 1 });
    await files(page).getByRole('button', { name: 'Refresh documents', exact: true }).click();
    await expect(files(page).getByRole('article').filter({ hasText: name })).toContainText(blocked ? 'Not available' : 'Available');
    if (blocked) await expect(files(page).getByRole('article').filter({ hasText: name }).getByRole('link', { name: /Download/ })).toHaveCount(0);
    else {
        const path = await files(page).getByRole('article').filter({ hasText: name }).getByRole('link', { name: /Download/ }).getAttribute('href');
        const download = await page.request.get(path, { headers: { Accept: 'application/octet-stream', ...(internal ? staff : {}) } });
        expect(download.status()).toBe(200); expect(download.headers()['cache-control']).toContain('no-store');
        expect(download.headers()['content-disposition']).toContain('attachment;'); expect((await download.body()).toString()).toBe(PDF);
    }
}
async function review(page, accept, correction = false, filename = 'fictional-evidence.pdf') {
    if (correction) await recordAction(page, 'Correct admissions decision');
    else await page.getByRole('button', { name: accept ? 'Accept application' : 'Reject application', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText(correction ? 'Reason for admissions correction' : 'Reason for admissions decision');
    await page.getByLabel(correction ? 'Reason for admissions correction' : 'Reason for admissions decision')
        .fill('Fictional reason after independent document and checklist review.');
    await page.getByRole('button', { name: 'Choose evidence', exact: true }).click();
    const blocked = page.getByLabel('fictional-blocked.pdf', { exact: true });
    if (await blocked.count()) await expect(blocked).toBeDisabled();
    await page.getByLabel(filename, { exact: true }).check();
    const [response] = await Promise.all([page.waitForResponse(r => r.url().endsWith(correction ? '/correction/review/' : '/decision/review/')),
        page.getByRole('button', { name: correction ? 'Review admissions correction' : 'Review admissions decision', exact: true }).click()]);
    expect(response.status()).toBe(200); return response.json();
}
async function interrupted(page, path, label, revise) {
    let original, attempts = 0;
    await page.route(path, async route => {
        const body = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++attempts === 1) {
            original = body; const saved = await route.fetch(); expect(saved.status()).toBe(200); return route.abort('failed');
        }
        expect(body).toEqual(original); await route.continue();
    });
    await page.getByRole('button', { name: label, exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retry).toBeEnabled(); await expect(page.getByRole('button', { name: revise, exact: true })).toBeDisabled();
    await retry.click(); await expect(retry).toHaveCount(0); expect(attempts).toBe(2);
    await page.unroute(path); return original;
}
async function finish(page, office, application) {
    const base = `/sis/applications/${application}`;
    const letter = await json(office, base + '/offer/review/', { action: 'issue', title: 'Fictional reviewed admission offer',
        message: 'Fictional required offer after the recorded outcome.', reason: 'Fictional deliberate letter.' }, staff);
    await json(office, base + '/offer/commit/', { review_token: letter.review_token }, staff);
    await page.reload(); await page.getByRole('button', { name: /^Admission offer for / }).click();
    await page.getByRole('button', { name: 'Accept offer', exact: true }).click();
    await page.getByRole('button', { name: 'Review', exact: true }).click(); await page.getByRole('button', { name: 'Confirm', exact: true }).click();
    await expect(page.getByText('Offer accepted', { exact: true })).toBeVisible();
    const matriculation = await json(office, base + '/matriculate/review/', { reason: 'Fictional separate student creation.' }, staff);
    await json(office, base + '/matriculate/commit/', { review_token: matriculation.review_token }, staff, 201);
    await register(page); const registered = await facts(page);
    expect(registered).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 }); return registered;
}

async function recoverDocumentHolds(page, office, application) {
    const base = `/sis/applications/${application}`;
    const holdPath = base + '/document-holds/';
    const documents = files(office);
    const button = name => documents.getByRole('button', { name, exact: true });
    await office.getByRole('button', { name: 'Documents', exact: true }).click();
    await button('Place person hold').click();
    await documents.getByLabel('Reason for hold', { exact: true }).fill('Fictional initial person preservation.');
    await button('Review hold change').click();
    await button('Confirm hold').click();
    await expect(button('Release person hold')).toBeVisible();

    let release, receipt, attempts = 0, readUnavailable = false;
    await office.route('**' + holdPath + 'confirm/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (++attempts === 1) {
            release = command; receipt = await response.json();
            return route.fulfill({ status: 503, json: {} });
        }
        expect(command).toEqual(release);
        expect(await response.json()).toEqual(receipt);
        readUnavailable = true;
        return route.fulfill({ response });
    });
    await office.route('**' + base + '/documents/', route => readUnavailable
        ? route.fulfill({ status: 409, json: {} })
        : route.continue());
    await button('Release person hold').click();
    await documents.getByLabel('Reason for release', { exact: true }).fill('Fictional reviewed person release.');
    await button('Review hold change').click();
    await button('Confirm release').click();
    await expect(button('Cancel hold change')).toBeDisabled();
    await button('Retry original hold confirmation').press('Enter');
    await expect(button('Retry reading current documents')).toBeEnabled();

    const current = await json(office, holdPath, undefined, staff);
    expect(current.scopes.person.active).toBe(false);
    const place = await json(office, holdPath + 'review/', {
        scope: 'case', action: 'place', revision: current.revision, reason: 'Fictional separate case hold.',
    }, staff);
    await json(office, holdPath + 'confirm/', place, staff);

    readUnavailable = false;
    await button('Retry reading current documents').press('Enter');
    await expect(button('Release application hold')).toBeVisible();
    await expect(button('Place person hold')).toBeVisible();
    expect(attempts).toBe(2);
    await office.unroute('**' + holdPath + 'confirm/');
    expect(await json(office, holdPath + 'confirm/', release, staff)).toEqual(receipt);
    await button('Hold history').click();
    await expect(documents.getByText('Fictional reviewed person release.', { exact: true })).toBeVisible();
    await expect(documents).toContainText('A case or person hold protects this file from removal.');
    const inventory = await json(page, `/portal/api/applications/${application}/documents/`);
    expect(inventory.items.map(item => item.name)).toEqual(['fictional-evidence.pdf']);
    expect(JSON.stringify(inventory)).not.toContain('Fictional separate case hold.');
    const path = await files(page).getByRole('link', { name: 'Download', exact: true }).getAttribute('href');
    const response = await page.request.get(path);
    expect(response.status()).toBe(200);
    expect(await response.text()).toBe(PDF);
}

test('saved checklist readiness and separately scanned evidence reach admission, offer acceptance and one charged registration', async ({ page }) => {
    test.setTimeout(150000);
    const { application, office, baseline } = await setup(page), base = `/sis/applications/${application}`;
    expect((await post(office, base + '/decision/review/', { decision: 'accept', reason: 'Fictional missing checklist refusal.', documents: [] }, staff)).status()).toBe(422);
    await checklist(office);
    await upload(page, 'fictional-evidence.pdf', false, false, true);
    await recoverDocumentHolds(page, office, application);
    expect(await facts(page)).toEqual(baseline);
    expect((await post(office, base + '/decision/review/', { decision: 'accept', reason: 'Fictional received is not verified.', documents: [] }, staff)).status()).toBe(422);
    await expect(page.getByRole('region', { name: /Application next steps/ })).toContainText('Fictional required record');
    expect(await page.locator('main').innerText()).not.toContain('Fictional restricted review note.');
    await completeChecklist(office); expect(await facts(page)).toEqual(baseline);
    await review(office, true);
    await expect(office.locator('#drawer-body')).toContainText('Required before acceptance');
    await office.setViewportSize({ width: 320, height: 1000 });
    expect((await new AxeBuilder({ page: office }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    const accepted = await interrupted(office, '**/decision/commit/', 'Confirm acceptance', 'Revise admissions decision');
    const history = await json(office, base + '/decision/history/', undefined, staff);
    expect(history.items.at(-1)).toMatchObject({ kind: 'decision', status: 'accepted', checklist: { required: true, ready: true }, evidence: [{ name: 'fictional-evidence.pdf' }] });
    const registered = await finish(page, office, application);
    await json(office, base + '/decision/commit/', accepted, staff); expect(await facts(page)).toEqual(registered);
    expect((await json(page, `/portal/api/applications/${application}/answers/?original=1`)).answers.statement).toBe('Fictional original evidence journey answers.');
});

test('rejection and corrected acceptance retain independent evidence while stale reviews and revoked correction authority preserve later facts', async ({ page }) => {
    test.setTimeout(180000);
    const { application, office, baseline } = await setup(page), base = `/sis/applications/${application}`;
    await checklist(office, 'pending'); await upload(page, 'fictional-evidence.pdf');
    await upload(page, 'fictional-blocked.pdf', false, true);
    await officeView(office); await upload(office, 'fictional-internal-review.pdf', true);
    const inventory = await json(page, `/portal/api/applications/${application}/documents/`);
    expect(inventory.items.map(file => file.name).sort()).toEqual(['fictional-blocked.pdf', 'fictional-evidence.pdf']);
    expect(await facts(page)).toEqual(baseline);
    await review(office, false);
    const rejected = await interrupted(office, '**/decision/commit/', 'Confirm rejection', 'Revise admissions decision');
    const afterRejection = await facts(page); expect(afterRejection).toMatchObject({ persons: 2, students: 0, credits: 0 });
    expect((await post(office, base + '/decision/correction/review/', { decision: 'accept', reason: 'Fictional readiness still required.', documents: [] }, staff)).status()).toBe(422);
    await completeChecklist(office); await review(office, true, true, 'fictional-internal-review.pdf');
    const savedCase = (await json(office, base + '/casework/', undefined, staff)).case;
    const values = Object.fromEntries(['office', 'work_status', 'follow_up_on', 'private_notes', 'next_step', 'items']
        .map(key => [key, savedCase[key]]));
    await json(office, base + '/casework/', { version: savedCase.version, claim: 'keep', assignee_id: null,
        values: { ...values, private_notes: 'Fictional newly saved staff review context.' } }, staff);
    const staffFiles = await json(office, base + '/documents/', undefined, staff);
    const retainedFile = staffFiles.items.find(file => file.name === 'fictional-internal-review.pdf');
    await json(office, base + `/documents/${retainedFile.id}/rescan/`, { version: retainedFile.version }, staff);
    const rescanned = await page.request.post('/fixture/admission-evidence-worker/');
    expect(await rescanned.json()).toMatchObject({ examined: 1, ready: 1 });
    await office.getByRole('button', { name: 'Confirm admissions correction', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('This review is no longer current');
    await expect(office.getByRole('button', { name: 'Confirm admissions correction', exact: true })).toBeDisabled();
    expect(await facts(page)).toEqual(afterRejection);
    await office.getByRole('button', { name: 'Revise admissions correction', exact: true }).click();
    await expect(office.getByLabel('Reason for admissions correction')).toHaveValue('Fictional reason after independent document and checklist review.');
    await office.route(`**${base}/documents/`, route => route.fulfill({ status: 503 }), { times: 1 });
    await office.getByRole('button', { name: 'Choose evidence', exact: true }).click();
    const drawer = office.locator('#drawer-body');
    await expect(drawer.getByRole('alert').filter({ hasText: 'Evidence choices could not be read.' })).toBeFocused();
    await office.getByRole('button', { name: 'Retry evidence read', exact: true }).press('Enter');
    await expect(office.getByLabel('fictional-internal-review.pdf', { exact: true })).toBeChecked();
    await office.getByRole('button', { name: 'Review admissions correction', exact: true }).click();
    await expect(drawer.getByRole('alert').filter({ hasText: 'Review or remove the changed and unavailable selections' })).toBeFocused();
    await office.getByRole('button', { name: 'Use current file revision for fictional-internal-review.pdf', exact: true }).press('Enter');
    await expect(office.getByLabel('fictional-internal-review.pdf', { exact: true })).toBeFocused();
    await office.getByRole('button', { name: 'Review admissions correction', exact: true }).click();
    await page.request.post('/fixture/admission-evidence-authority/');
    await office.getByRole('button', { name: 'Confirm admissions correction', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    expect(await office.locator('#drawer-body').innerText()).not.toContain('fictional-internal-review.pdf');
    expect(await facts(page)).toEqual(afterRejection);
    await page.request.post('/fixture/admission-evidence-authority/?restore=1');
    await officeView(office); await review(office, true, true, 'fictional-internal-review.pdf');
    const corrected = await interrupted(office, '**/correction/commit/', 'Confirm admissions correction', 'Revise admissions correction');
    const history = await json(office, base + '/decision/history/', undefined, staff);
    const outcomes = history.items.filter(item => ['decision', 'correction'].includes(item.kind));
    expect(outcomes.map(item => item.evidence.map(file => file.name))).toEqual([['fictional-evidence.pdf'], ['fictional-internal-review.pdf']]);
    const registered = await finish(page, office, application);
    await json(office, base + '/decision/commit/', rejected, staff);
    await json(office, base + '/decision/correction/commit/', corrected, staff); expect(await facts(page)).toEqual(registered);
    const ownerHistory = await json(page, `/portal/api/applications/${application}/history/`);
    expect(JSON.stringify(ownerHistory)).not.toContain('fictional-internal-review.pdf');
    expect((await post(office, base + '/decision/correction/commit/', corrected, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(`/portal/api/applications/${application}/documents/`, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
