const { test, expect } = require('@playwright/test');
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { recordAction, workspaceTool } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const region = page => page.getByRole('region', { name: 'Application withdrawal', exact: true });
const button = (page, name) => region(page).getByRole('button', { name, exact: true });
const payload = req => JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json'));
test.use({ timezoneId: 'UTC' });
async function json(page, path, data, headers = {}, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function officeView(office) {
    await office.goto('/admin/workspace/applications/'); await office.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await office.getByLabel('Search this workspace', { exact: true }).press('Enter'); await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await expect(office.getByLabel('Answer version', { exact: true })).toBeEnabled();
}
async function setup(page) {
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    const ids = await start(page, '?applicant=1&admission_return=1&withdrawal_policy=1'); await page.goto('/portal/apply/');
    await page.getByLabel('Choose your academic program').selectOption(ids.program); await page.getByLabel('When would you like to begin?').selectOption(ids.term);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await page.getByRole('textbox', { name: 'Your study plans', exact: true }).fill('Fictional original plans retained across withdrawal resolution.');
    await page.getByRole('button', { name: 'Review answers', exact: true }).click(); await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    const application = (await json(page, '/portal/api/applications/')).items[0].id;
    const office = await page.context().newPage(); office.on('pageerror', e => errors.push(e.message));
    await office.setExtraHTTPHeaders(staff); await officeView(office);
    return { ids, application, office, errors, owner: `/portal/api/applications/${application}/withdrawal/`, base: `/sis/applications/${application}/withdrawal/` };
}
async function policy(s, mode) {
    const current = await json(s.office, '/sis/admission-policy/', undefined, staff);
    await json(s.office, '/sis/admission-policy/', { area: 'withdrawals', mode, revision: current.withdrawals.revision }, staff);
}
async function ownerView(page) {
    await page.goto('/portal/student/applications/'); await page.getByRole('button', { name: /^Withdrawal for / }).click();
    await expect(region(page).getByRole('heading', { name: 'Application withdrawal', exact: true })).toBeVisible();
}
async function review(page, label, reason, office = false) {
    await button(page, label).click();
    if (reason !== null) await region(page).getByLabel(office ? 'Response to applicant' : 'Reason for withdrawal', { exact: true }).fill(reason);
    await button(page, 'Review').click(); await expect(button(page, 'Confirm')).toBeEnabled();
}
async function queue(s) {
    await s.office.goto('/admin/workspace/applications/'); await workspaceTool(s.office, 'Review applicant withdrawal requests');
    await expect(s.office.locator('#drawer-body')).toContainText('Fictional Browser Student'); await s.office.getByRole('button', { name: 'Review application', exact: true }).click();
    await expect(button(s.office, 'Approve withdrawal')).toBeVisible();
}
async function recover(page, base, lookup = false) {
    const reference = await region(page).locator('code').innerText();
    let command, receipt, writes = 0, failRead = false;
    await page.route(`**${base}`, route => {
        if (failRead) { failRead = false; return route.fulfill({ status: 409, json: { error: 'Fictional unavailable required current read.' } }); }
        return route.continue();
    });
    await page.route(`**${base}commit/`, async route => {
        const original = payload(route.request()); writes++;
        if (writes === 1) { command = original; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json(); return route.abort('failed'); }
        expect(original).toEqual(command); if (writes === 2) failRead = true; await route.continue();
    });
    await button(page, 'Confirm').click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(button(page, 'Revise')).toBeDisabled(); await expect(button(page, 'Refresh withdrawal requests')).toBeDisabled();
    const url = page.url(); await page.locator('a[href]').first().dispatchEvent('click'); expect(page.url()).toBe(url);
    expect(await page.evaluate(() => { const event = new Event('beforeunload', { cancelable: true }); dispatchEvent(event); return event.defaultPrevented; })).toBe(true);
    await page.keyboard.press('Escape'); await expect(retry).toBeVisible();
    if (lookup) {
        const response = page.waitForResponse(r => r.url().includes(base + 'receipts/'));
        await button(page, 'Check saved withdrawal confirmation').press('Enter');
        const read = await response;
        expect(read.status()).toBe(200);
        expect(read.headers()['cache-control']).toContain('no-store');
        expect((await read.json()).result).toEqual(receipt);
    } else {
        await retry.press('Enter'); await expect(retry).toBeEnabled(); await retry.press('Enter');
    }
    await expect(retry).toHaveCount(0);
    expect(writes).toBe(lookup ? 1 : 3); await page.unroute(`**${base}`); await page.unroute(`**${base}commit/`); return { command, receipt, reference };
}
async function returnAndRegister(page, s, apiReturn = false) {
    if (apiReturn) {
        const preview = await json(s.office, `/sis/applications/${s.application}/review-state/review/`, {
            withdraw: false, reason: 'Fictional independent return for a new admissions review.',
        }, staff);
        await json(s.office, `/sis/applications/${s.application}/review-state/commit/`, { review_token: preview.review_token }, staff);
    } else {
        await officeView(s.office); await recordAction(s.office, 'Return to review');
        await expect(s.office.locator('#drawer-title')).toHaveText('Return to review');
        await s.office.getByRole('textbox', { name: 'Reason for this change', exact: true }).fill('Fictional independent return for a new admissions review.');
        await s.office.getByRole('button', { name: 'Review change', exact: true }).click(); await s.office.getByRole('button', { name: 'Confirm return to review', exact: true }).click();
        await expect(s.office.getByRole('button', { name: 'Accept application', exact: true })).toBeVisible();
    }
    const app = `/sis/applications/${s.application}/`, decision = await json(s.office, app + 'decision/review/', { decision: 'accept', reason: 'Fictional new admissions decision after return.', documents: [] }, staff);
    await json(s.office, app + 'decision/commit/', { review_token: decision.review_token }, staff);
    const letter = await json(s.office, app + 'offer/review/', { action: 'issue', title: 'Fictional fresh offer after withdrawal', message: 'Fictional current intake and admission offer.', respond_by: '', reason: 'Fictional new required letter.' }, staff);
    await json(s.office, app + 'offer/commit/', { review_token: letter.review_token }, staff); await page.goto('/portal/student/applications/');
    const accepted = await json(page, `/portal/api/applications/${s.application}/offer/review/`, { action: 'accept' });
    await json(page, `/portal/api/applications/${s.application}/offer/commit/`, { review_token: accepted.review_token });
    const matriculate = await json(s.office, app + 'matriculate/review/', { reason: 'Fictional separate matriculation after fresh offer acceptance.' }, staff);
    await json(s.office, app + 'matriculate/commit/', { review_token: matriculate.review_token }, staff, 201); await register(page);
    const registered = await facts(page); expect(registered).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 }); return registered;
}
test('a changed owner policy requires a deliberate direct withdrawal and preserves it through return, matriculation and charged registration', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page); await ownerView(page);
    await review(page, 'Request withdrawal', 'Fictional approval request must never become a direct withdrawal.');
    const before = await facts(page); await policy(s, 'direct');
    const refused = page.waitForResponse(r => r.url().endsWith('/withdrawal/commit/') && r.request().method() === 'POST');
    await button(page, 'Confirm').click(); const response = await refused; expect(response.status()).toBe(409); const old = payload(response.request()); expect(await facts(page)).toEqual(before);
    await button(page, 'Revise').click(); await expect(region(page)).toContainText('The selected request or action is no longer available'); await expect(button(page, 'Confirm')).toHaveCount(0);
    await button(page, 'Withdraw application').click(); await expect(region(page).getByLabel('Reason for withdrawal', { exact: true })).toHaveValue('');
    await region(page).getByLabel('Reason for withdrawal', { exact: true }).fill('Fictional deliberate direct withdrawal under the current policy.');
    await button(page, 'Review').click(); const direct = await recover(page, s.owner, true);
    expect(direct.receipt.status).toBe('withdrawn'); expect((await json(page, s.owner)).application_status).toBe('withdrawn'); expect((await facts(page)).students).toBe(0);
    const registered = await returnAndRegister(page, s);
    expect(await json(page, s.owner + 'commit/', direct.command)).toEqual(direct.receipt); await json(page, s.owner + 'commit/', old, {}, 409); expect(await facts(page)).toEqual(registered);
    const current = await json(page, s.owner); expect(current.application_status).toBe('matriculated'); expect(current.items).toHaveLength(1);
    const answers = await json(page, `/portal/api/applications/${s.application}/answers/?original=1`); expect(answers.answers.statement).toBe('Fictional original plans retained across withdrawal resolution.');
    expect((await post(page, s.owner + 'commit/', direct.command, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(s.owner, { headers: { 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await facts(page)).toEqual(registered); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});
test('cancelled and replaced requests cannot redirect an old staff approval before explicit closure and independently authorized withdrawal', async ({ page }) => {
    test.setTimeout(240000); const s = await setup(page), before = await facts(page); await ownerView(page);
    await page.getByRole('button', { name: /^Next steps for / }).click();
    const nextSteps = page.getByRole('region', { name: 'Current application status', exact: true });
    const shortcut = page.getByRole('button', { name: 'Open withdrawal request', exact: true });
    const pending = 'A withdrawal request is awaiting admissions review.';
    await expect(nextSteps).toContainText('Submitted for review');
    await expect(nextSteps).not.toContainText(pending);
    await review(page, 'Request withdrawal', 'Fictional first applicant request.'); const first = await recover(page, s.owner, true); expect(await facts(page)).toEqual(before);
    await expect(nextSteps).toContainText(pending);
    await expect(nextSteps).toContainText('Submitted for review');
    await expect(nextSteps).not.toContainText('Fictional first applicant request.');
    await page.getByRole('button', { name: /^Withdrawal for / }).click();
    await expect(region(page)).toBeHidden();
    const lookedUp = page.waitForResponse(response =>
        new URL(response.url()).pathname === s.owner && response.request().method() === 'GET');
    await shortcut.press('Enter');
    expect((await (await lookedUp).json()).application_id).toBe(s.application);
    await expect(region(page).getByRole('heading', { name: 'Application withdrawal', exact: true })).toBeFocused();
    expect(await facts(page)).toEqual(before);
    await queue(s); await review(s.office, 'Approve withdrawal', 'Fictional retained response to the first request.', true);
    await review(page, 'Cancel request', null); const cancelled = await recover(page, s.owner, true); expect(await facts(page)).toEqual(before);
    await expect(nextSteps).toContainText('Submitted for review');
    await expect(nextSteps).not.toContainText(pending);
    await expect(shortcut).toHaveCount(0);
    await ownerView(page);
    await region(page).getByText('Find a saved withdrawal confirmation', { exact: true }).click();
    for (const [saved, outcome] of [[first, 'Awaiting staff review'], [cancelled, 'Request cancelled']]) {
        await region(page).getByLabel('Withdrawal confirmation reference').fill(saved.reference.toLowerCase());
        await button(page, 'Check saved withdrawal confirmation').press('Enter');
        const original = region(page).locator('details [role=status]');
        await expect(original).toBeFocused();
        await expect(original).toContainText(outcome);
        await expect(original.getByRole('heading', { name: 'Current status of this withdrawal request', exact: true })
            .locator('xpath=following-sibling::p[1]')).toContainText('Request cancelled');
        await expect(original).not.toContainText('Fictional first applicant request.');
    }
    await review(page, 'Request withdrawal', 'Fictional second applicant request.'); const second = await recover(page, s.owner); expect(second.receipt.request_id).not.toBe(first.receipt.request_id);
    const refused = s.office.waitForResponse(r => r.url().endsWith('/withdrawal/commit/') && r.request().method() === 'POST'); await button(s.office, 'Confirm').click(); expect((await refused).status()).toBe(409);
    await s.office.route(`**${s.base}`, route => route.fulfill({ status: 503, json: { error: 'Fictional unavailable current requests.' } }), { times: 1 });
    await button(s.office, 'Revise').click(); await expect(region(s.office)).toContainText('Your draft is retained');
    await expect(region(s.office).getByLabel('Response to applicant', { exact: true })).toHaveValue('Fictional retained response to the first request.');
    await button(s.office, 'Revise').click(); await expect(region(s.office)).toContainText('The selected request or action is no longer available');
    await expect(button(s.office, 'Confirm')).toHaveCount(0); await expect(region(s.office).getByRole('textbox')).toHaveCount(0); expect(await facts(page)).toEqual(before);
    await review(s.office, 'Approve withdrawal', 'Fictional approval without current duty must fail.', true); await page.request.post('/fixture/admission-return-authority/');
    await button(s.office, 'Confirm').click(); await expect(region(s.office)).toContainText('Private workflow details have been cleared'); expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/admission-return-authority/?restore=1'); await queue(s);
    await review(s.office, 'Close request', 'Fictional explicit closure leaves this application submitted.', true); const closed = await recover(s.office, s.base, true); expect(closed.receipt.status).toBe('declined'); expect(await facts(page)).toEqual(before);
    await ownerView(page); await review(page, 'Request withdrawal', 'Fictional third applicant request deliberately reviewed.'); const third = await recover(page, s.owner);
    await queue(s); await review(s.office, 'Approve withdrawal', 'Fictional independently authorized final withdrawal.', true); const approved = await recover(s.office, s.base, true);
    expect(approved.receipt.status).toBe('approved'); expect((await json(page, s.owner)).application_status).toBe('withdrawn');
    const registered = await returnAndRegister(page, s);
    for (const saved of [first, cancelled, second, third]) expect(await json(page, s.owner + 'commit/', saved.command)).toEqual(saved.receipt);
    for (const saved of [closed, approved]) expect(await json(s.office, s.base + 'commit/', saved.command, staff)).toEqual(saved.receipt);
    expect(await facts(page)).toEqual(registered); expect((await json(page, s.owner)).items).toHaveLength(3);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});

test('genuine withdrawal pages return to the selected request and preserve its approval through fresh admission and registration', async ({ page }) => {
    test.setTimeout(240000); const s = await setup(page), office = s.office;
    const person = (await json(page, '/portal/api/me/')).person.id;
    async function requestWithdrawal(id) {
        const path = `/portal/api/applications/${id}/withdrawal/`;
        const preview = await json(page, path + 'review/', { action: 'request', request_id: null,
            reason: 'Fictional applicant request; protected wording excluded from queue responses.' });
        const command = { review_token: preview.review_token };
        return { command, receipt: await json(page, path + 'commit/', command) };
    }
    for (let n = 0; n < 20; n++) {
        const operation = await json(office, '/sis/ui/operation-id/', undefined, staff);
        const app = await json(office, '/sis/applications/', { application_id: operation.id, person_id: person,
            program_id: s.ids.program, entry_term_id: s.ids.term }, staff, 201);
        await requestWithdrawal(app.id);
    }
    const original = await requestWithdrawal(s.application), before = await facts(page);
    const path = '/sis/admissions/withdrawal-requests/'; let lost = true; const reads = [];
    await office.route('**' + path + '**', async route => {
        const query = Object.fromEntries(new URL(route.request().url()).searchParams); reads.push(query);
        const response = await route.fetch(); expect(response.status()).toBe(200);
        expect(JSON.stringify(await response.json())).not.toContain('protected wording');
        if (lost && query.after) { lost = false; return route.abort('failed'); }
        return route.fulfill({ response });
    });
    await office.getByRole('button', { name: 'Close record', exact: true }).click();
    await workspaceTool(office, 'Review applicant withdrawal requests');
    await expect(office.locator('[data-admission-queue-row]')).toHaveCount(20);
    await office.getByRole('button', { name: 'Next requests', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Retry queue page', exact: true })).toBeVisible();
    await office.getByRole('button', { name: 'Retry queue page', exact: true }).click();
    await expect(office.locator('[data-admission-queue-row]')).toHaveCount(1);
    expect(reads.at(-1)).toEqual(reads.at(-2)); const accepted = reads.at(-1);
    await office.getByRole('button', { name: 'Review application', exact: true }).click();
    await expect(button(office, 'Approve withdrawal')).toBeVisible();
    await expect(office.getByLabel('Answer version', { exact: true })).toBeEnabled();
    await office.getByRole('button', { name: 'Back to withdrawal queue', exact: true }).click();
    await expect(office.locator('[data-admission-queue-row]')).toBeFocused(); expect(reads.at(-1)).toEqual(accepted);
    expect(await facts(page)).toEqual(before);
    await office.getByRole('button', { name: 'Review application', exact: true }).click();
    await review(office, 'Approve withdrawal', 'Fictional deliberate approval of the selected application request.', true);
    const approved = await recover(office, s.base); expect(approved.receipt.status).toBe('approved');
    await expect(office.getByRole('button', { name: 'Return to review', exact: true })).toBeVisible();
    await expect(office.getByLabel('Answer version', { exact: true })).toBeEnabled();
    await expect(office.getByRole('button', { name: 'Back to withdrawal queue', exact: true })).toBeVisible();
    await office.getByRole('button', { name: 'Back to withdrawal queue', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('The selected work is no longer on this page');
    await expect(office.locator('[data-admission-queue-row]')).toHaveCount(0); expect(reads.at(-1)).toEqual(accepted);
    expect(await json(page, s.owner + 'commit/', original.command)).toEqual(original.receipt);
    expect((await json(page, s.owner)).application_status).toBe('withdrawn');
    const registered = await returnAndRegister(page, s, true);
    expect(await json(office, s.base + 'commit/', approved.command, staff)).toEqual(approved.receipt);
    expect(await json(page, s.owner + 'commit/', original.command)).toEqual(original.receipt); expect(await facts(page)).toEqual(registered);
    await office.unroute('**' + path + '**');
    await office.getByRole('button', { name: 'Close record', exact: true }).click();
    await workspaceTool(office, 'Review applicant withdrawal requests');
    await expect(office.locator('[data-admission-queue-row]')).toHaveCount(20);
    let arrive, release; const held = new Promise(resolve => { arrive = resolve; }), gate = new Promise(resolve => { release = resolve; }); let hold = true;
    await office.route('**' + path + '**', async route => {
        if (!hold) return route.continue(); hold = false;
        const response = await route.fetch(); expect(response.status()).toBe(200); arrive(); await gate; return route.fulfill({ response });
    });
    await office.getByRole('button', { name: 'Refresh requests', exact: true }).click(); await held;
    await page.request.post('/fixture/admission-return-authority/?matriculation=1');
    await office.getByRole('button', { name: 'Back to Admissions', exact: true }).click();
    await workspaceTool(office, 'Review applicant withdrawal requests');
    await expect(office.locator('#drawer-body')).toContainText('Private admissions queue details and filters have been cleared');
    const replied = office.waitForResponse(r => new URL(r.url()).pathname === path && r.status() === 200); release(); await replied;
    await expect(office.locator('[data-admission-queue-row]')).toHaveCount(0);
    expect(await facts(page)).toEqual(registered); expect(s.errors).toEqual([]);
});

test('Next steps returns from older withdrawals to the actual pending request before cancellation', async ({ page }) => {
    test.setTimeout(180000);
    const s = await setup(page);
    async function decide(action, request_id, reason) {
        const review = await json(page, s.owner + 'review/', { action, request_id, reason });
        return json(page, s.owner + 'commit/', { review_token: review.review_token });
    }
    for (let i = 1; i <= 10; i++) {
        const prior = await decide('request', null, 'Fictional past request ' + i + '.');
        await decide('cancel', prior.request_id, '');
    }
    const latest = await decide('request', null, 'Fictional pending request for review.');
    const before = await facts(page);
    await ownerView(page);
    await page.getByRole('button', { name: /^Next steps for / }).click();
    await button(page, 'Earlier requests').press('Enter');
    await expect(region(page)).toContainText('Fictional past request 1.');
    await expect(region(page)).not.toContainText('Fictional pending request for review.');
    await expect(button(page, 'Cancel request')).toHaveCount(0);
    await page.getByRole('button', { name: 'Open withdrawal request', exact: true }).press('Enter');
    await expect(region(page)).toContainText('Fictional pending request for review.');
    await expect(region(page)).not.toContainText('Fictional past request 1.');
    await expect(region(page).getByRole('heading', { name: 'Application withdrawal', exact: true })).toBeFocused();
    await review(page, 'Cancel request', null);
    await expect(region(page)).toContainText(latest.request_id);
    await button(page, 'Confirm').press('Enter');
    await expect(button(page, 'Request withdrawal')).toBeVisible();
    expect((await json(page, s.owner)).items[0]).toMatchObject({ id: latest.request_id, status: 'cancelled' });
    expect(await facts(page)).toEqual(before);
    expect(s.errors).toEqual([]);
});
