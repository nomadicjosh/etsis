const { expect } = require('@playwright/test');

async function start(page, query = '') {
    const response = await page.request.post(`/fixture/start/${query}`);
    expect(response.status()).toBe(200);
    return response.json();
}

async function facts(page) {
    const response = await page.request.get('/fixture/facts/');
    expect(response.status()).toBe(200);
    return response.json();
}

async function post(page, path, data, headers = {}) {
    const token = await page.locator('#campus-csrf input, #csrf-store input').inputValue();
    return page.request.post(path, { form: { _workspace_json: JSON.stringify(data) },
        headers: { Accept: 'application/json', 'X-CSRF-Token': token, ...headers } });
}

async function register(page, linkedTerm = null) {
    if (linkedTerm === null) await page.goto('/portal/student/registration/');
    else {
        await expect(page).toHaveURL('/portal/student/registration/?term=' + linkedTerm);
        await expect(page.getByRole('combobox', { name: 'Academic term', exact: true })).toHaveValue(linkedTerm);
    }
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
}

async function drop(page) {
    await page.goto('/portal/student/registration/'); await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    const done = page.waitForResponse(r => new URL(r.url()).pathname === '/portal/api/drop/');
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    expect((await done).status()).toBe(200); await expect(page.getByRole('dialog')).toBeHidden();
}

async function admit(page, ids, searchMore = false) {
    await page.goto('/portal/apply/');
    const before = await facts(page);
    expect(before).toMatchObject({ persons: 1, students: 0, credits: 0 });
    if (searchMore) {
        const choice = page.getByLabel('Choose your academic program');
        await expect(choice.locator('option[value="' + ids.program + '"]')).toHaveCount(0);
        await page.getByText('Search all academic programs', { exact: true }).click();
        await page.route('**/portal/api/programs/**', route => route.fulfill({ status: 429, json: {} }), { times: 1 });
        await page.getByRole('button', { name: 'Show more programs' }).press('Enter');
        await page.getByRole('button', { name: 'Retry program search' }).press('Enter');
        await expect(choice.locator('option[value="' + ids.program + '"]')).toHaveCount(1);
        expect(await facts(page)).toEqual(before);
    }
    await page.getByLabel('Choose your academic program').selectOption(ids.program);
    await page.getByLabel('When would you like to begin?').selectOption(ids.term);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await page.getByRole('textbox', { name: 'Your study plans', exact: true }).fill('Fictional private browser study plans.');
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('Submitted');
    const applications = await page.request.get('/portal/api/applications/');
    const application = (await applications.json()).items[0].id;
    const staff = { 'X-Fictional-Staff': '1' };
    const base = `/sis/applications/${application}`;
    const accept = await post(page, `${base}/decision/review/`, {
        decision: 'accept', reason: 'Fictional admission approval.', documents: [],
    }, staff);
    expect(accept.status()).toBe(200);
    const accepted = await post(page, `${base}/decision/commit/`, { review_token: (await accept.json()).review_token }, staff);
    expect(accepted.status()).toBe(200);
    const offer = await post(page, `${base}/offer/review/`, {
        action: 'issue', title: 'Fictional browser offer', message: 'Welcome to the fictional program.',
        respond_by: '', reason: 'Fictional required admission offer.',
    }, staff);
    expect(offer.status()).toBe(200);
    expect((await post(page, `${base}/offer/commit/`, { review_token: (await offer.json()).review_token }, staff)).status()).toBe(200);
    const premature = await post(page, `${base}/matriculate/review/`, { reason: 'Fictional pending offer check.' }, staff);
    expect(premature.status()).toBe(422);
    expect((await facts(page)).students).toBe(0);
    await page.reload();
    await page.getByRole('button', { name: /^Admission offer for / }).click();
    await page.getByRole('button', { name: 'Accept offer', exact: true }).click();
    await page.getByRole('button', { name: 'Review', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm', exact: true }).click();
    await expect(page.getByText('Offer accepted', { exact: true })).toBeVisible();
    const matriculate = await post(page, `${base}/matriculate/review/`, { reason: 'Fictional reviewed matriculation.' }, staff);
    expect(matriculate.status()).toBe(200);
    const command = { review_token: (await matriculate.json()).review_token };
    const result = await post(page, `${base}/matriculate/commit/`, command, staff);
    expect(result.status()).toBe(201);
    const current = await facts(page);
    expect(current).toMatchObject({ persons: 1, students: 1, credits: 0 });
    expect((await post(page, `${base}/matriculate/commit/`, command, staff)).status()).toBe(201);
    expect(await facts(page)).toEqual(current);
    return (await (await page.request.get('/portal/api/me/')).json());
}

async function recoverNoticeAcknowledgment(page, source, openLabel, linkLabel) {
    const pattern = `**/portal/api/${source}-updates/*/read/`;
    const acknowledgments = [];
    await page.route(pattern, async route => {
        const sent = route.request();
        acknowledgments.push({ url: sent.url(), body: sent.postData() });
        if (acknowledgments.length === 1) {
            const accepted = await route.fetch();
            expect(accepted.status()).toBe(200);
            expect(accepted.headers()['cache-control']).toContain('no-store');
            return route.abort('failed');
        }
        await route.continue();
    });
    const dialog = page.locator('.workspace-notification-dialog');
    await dialog.getByRole('button', { name: openLabel, exact: true }).press('Enter');
    await expect(dialog.getByRole('alert')).toBeFocused();
    const target = dialog.getByRole('link', { name: linkLabel, exact: true });
    await expect(target).toHaveCount(0);
    await dialog.getByRole('button', { name: 'Retry opening this update', exact: true }).press('Enter');
    await expect(target).toBeVisible();
    expect(acknowledgments).toHaveLength(2);
    expect(acknowledgments[1]).toEqual(acknowledgments[0]);
    await page.unroute(pattern);
}

module.exports = { start, facts, post, register, drop, admit, recoverNoticeAcknowledgment };
