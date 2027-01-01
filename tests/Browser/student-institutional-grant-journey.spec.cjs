const { test, expect } = require('@playwright/test');
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const body = page => page.locator('#drawer-body, #campus-dialog-body').filter({ visible: true });
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional confidential institutional grant evidence.';
const reference = 'FICTIONAL.VERIFIED.FUNDING.001';
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const identity = f => ({ persons: f.persons, students: f.students, enrollment: f.enrollment_id, credit: f.credit_id, credits: f.credits });
test.use({ timezoneId: 'UTC' });
async function json(page, path, data, headers = staff, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function aid(s, denied = false) {
    const p = s.office; await p.goto('/admin/workspace/accounts/'); await p.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(p, 'Institutional financial aid'); if (!denied) await expect(body(p)).toContainText('institutional grant offers');
}
async function recover(page, owner = false, failedRead = false, current = 'packages/*/') {
    const base = (owner ? '/portal/api' : '/sis') + '/aid/'; let command, receipt, attempts = 0, interrupt = false;
    const operation = await body(page).locator('[data-aid-reference]').textContent();
    if (failedRead) await page.route('**' + base + current, async route => {
        if (interrupt) { interrupt = false; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted current aid read.' } }); }
        await route.continue();
    });
    await page.route('**' + base + 'confirm/', async route => {
        const data = payload(route.request());
        if (++attempts === 1) {
            command = data; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json();
            if (!failedRead) return route.abort('failed'); interrupt = true; return route.fulfill({ response });
        }
        expect(data).toEqual(command); await route.continue();
    });
    await button(page, 'Confirm reviewed aid decision').click(); const retry = button(page, failedRead ? 'Reload recorded aid decision' : 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(button(page, 'Refresh aid details')).toBeDisabled();
    await expect(body(page).locator('form input, form textarea').first()).toBeDisabled(); await page.keyboard.press('Escape'); await expect(retry).toBeVisible();
    await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0); expect(attempts).toBe(failedRead ? 1 : 2);
    await page.unroute('**' + base + 'confirm/'); if (failedRead) await page.unroute('**' + base + current);
    return { path: base + 'confirm/', command, receipt, owner, operation };
}
async function publish(s, name, liability, existing = null) {
    const p = s.office; await aid(s); await button(p, 'Institutional award types').click();
    if (existing) await body(p).locator('section.card').filter({ has: p.getByRole('heading', { name: existing, exact: true }) }).getByRole('button', { name: 'Revise award type', exact: true }).click();
    else await button(p, 'Publish an award type').click();
    await body(p).getByLabel('Award type name', { exact: true }).fill(name); await button(p, 'Load liability accounts').click();
    await body(p).getByLabel('Award liability account', { exact: true }).selectOption(liability);
    await body(p).getByLabel('Private staff reason', { exact: true }).fill(reason);
    await button(p, 'Review aid decision').click(); await expect(button(p, 'Confirm reviewed aid decision')).toBeVisible();
    const accepted = await recover(p, false, true, 'funds/*/'); return { ...accepted, name, id: accepted.receipt.id };
}
async function setup(page) {
    const ids = await start(page, '?institutional_grants=1'); await page.clock.setFixedTime(new Date('2026-08-10T17:00:00Z')); await register(page);
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await office.goto('/admin/workspace/accounts/');
    await office.getByRole('button', { name: 'Tuition and invoices', exact: false }).click(); await button(office, 'Review term bill').click();
    await button(office, 'Review and issue invoice').click(); await body(office).getByLabel('Invoice due date', { exact: false }).fill('2026-08-31');
    await body(office).getByLabel('Reason for this billing decision', { exact: false }).fill(reason);
    await button(office, 'Review billing decision').click(); await button(office, 'Confirm billing decision').click(); await expect(body(office)).toContainText('INV-');
    const print = await body(office).getByRole('link', { name: /print/i }).getAttribute('href');
    const originalInvoice = await (await office.request.get(print)).text(), before = await facts(page); expect(before.balance_minor).toBe(40001);
    const s = { ids, office, before, print, originalInvoice };
    s.first = await publish(s, 'Fictional original first grant', ids.grant_liability);
    s.second = await publish(s, 'Fictional second grant', ids.second_grant_liability); return s;
}
async function offer(s, title, two = true) {
    const p = s.office; await aid(s); await button(p, 'Offer an aid package').click();
    await body(p).getByLabel('Aid package title', { exact: true }).fill(title);
    await body(p).getByLabel('Terms shown to the student', { exact: true }).fill('Fictional grant for the current institutional term charges.');
    await body(p).getByLabel('Acceptance deadline (UTC)', { exact: true }).fill('2026-08-31');
    await body(p).getByLabel('Earliest disbursement date', { exact: true }).fill('2026-08-10');
    await body(p).getByLabel('Award type', { exact: true }).first().selectOption(s.first.id);
    await body(p).getByLabel('Award amount (USD)', { exact: true }).first().fill('100');
    if (two) {
        await button(p, 'Add an award').click(); await body(p).getByLabel('Award type', { exact: true }).last().selectOption(s.second.id);
        await body(p).getByLabel('Award amount (USD)', { exact: true }).last().fill('50');
    }
    await body(p).getByLabel('Private staff reason', { exact: true }).fill(reason); await button(p, 'Review aid decision').click();
    await expect(button(p, 'Confirm reviewed aid decision')).toBeVisible(); return { ...await recover(p), title };
}
async function show(s, page, pkg, owner = false) {
    if (owner) {
        await page.goto('/portal/student/accounts/'); await page.getByRole('button', { name: 'Institutional financial aid', exact: true }).click();
    } else await aid(s);
    await body(page).locator('section.card').filter({ has: page.getByRole('heading', { name: pkg.title, exact: true }) }).getByRole('button', { name: 'View aid package', exact: true }).click();
}
async function action(s, page, pkg, kind, owner = false) {
    await show(s, page, pkg, owner);
    const labels = { accept: 'Accept aid package', decline: 'Decline aid package', cancel: 'Withdraw this offer', disburse: 'Disburse accepted aid', return: 'Return disbursed aid' };
    await button(page, labels[kind]).click();
    if (owner) await body(page).getByLabel('I reviewed the amounts and terms and confirm this decision', { exact: true }).check();
    else await body(page).getByLabel('Private staff reason', { exact: true }).fill(reason);
    if (kind === 'disburse') {
        await body(page).getByLabel('Funding verification reference', { exact: true }).fill(reference);
        await body(page).getByLabel('I verified institutional eligibility, award conditions and available funding', { exact: true }).check();
    }
    await button(page, 'Review aid decision').click(); await expect(button(page, 'Confirm reviewed aid decision')).toBeVisible();
}
async function ownerRecord(s, page, pkg, status) {
    await show(s, page, pkg, true); const data = await json(page, `/portal/api/aid/packages/${pkg.receipt.id}/`, undefined, {});
    expect(data.definition.status).toBe(status); expect(JSON.stringify(data)).not.toMatch(/confidential|VERIFIED.FUNDING|liability|actor_id|fund_id|review_token/);
    await expect(button(page, 'Disburse accepted aid')).toHaveCount(0); return data;
}
async function originals(s, page, accepted, final) {
    for (const item of accepted) expect(await json(item.owner ? page : s.office, item.path, item.command, item.owner ? {} : staff)).toEqual(item.receipt);
    expect(await facts(page)).toEqual(final); expect(await (await s.office.request.get(s.print)).text()).toBe(s.originalInvoice);
    for (const view of [page, s.office]) expect(await view.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
}
test('actual owner acceptance precedes two-source grant disbursement and return using retained liabilities after a later award publication', async ({ page }) => {
    test.setTimeout(240000); const s = await setup(page), p = s.office, pkg = await offer(s, 'Fictional first package');
    expect((await facts(page)).financial_digest).toBe(s.before.financial_digest);
    const republished = await publish(s, 'Fictional revised first grant', s.ids.second_grant_liability, s.first.name);
    const beforeBrowse = await facts(page);
    const listPath = `/portal/api/aid/accounts/${s.before.account_id}/`;
    const packagePath = `/portal/api/aid/packages/${pkg.receipt.id}/`;
    const interrupted = path => page.route('**' + path,
        route => route.fulfill({ status: 409, json: { error: 'Fictional interrupted grant read.' } }), { times: 1 });
    const retryRead = async path => {
        await expect(body(page).getByRole('alert')).toBeFocused();
        const response = page.waitForResponse(reply => new URL(reply.url()).pathname === path);
        await button(page, 'Retry aid read').press('Enter');
        const reply = await response;
        expect(reply.status()).toBe(200);
        expect(reply.headers()['cache-control']).toContain('no-store');
    };
    await interrupted(listPath);
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Institutional financial aid', exact: true }).click();
    await retryRead(listPath);
    await interrupted(packagePath);
    await button(page, 'View aid package').click();
    await retryRead(packagePath);
    await expect(body(page)).toContainText(s.first.name);
    await button(page, 'Back to aid packages').press('Enter');
    await expect(button(page, 'View aid package')).toBeFocused();
    const outside = await page.request.get(packagePath, { headers: { 'X-Fictional-Outsider': '1' } });
    expect(outside.status()).toBe(403);
    expect(outside.headers()['cache-control']).toContain('no-store');
    expect(await facts(page)).toEqual(beforeBrowse);
    await action(s, page, pkg, 'accept', true); const accepted = await recover(page, true, true); expect((await facts(page)).financial_digest).toBe(s.before.financial_digest);
    const id = pkg.receipt.id; await json(p, `/portal/api/aid/packages/${id}/review/`, { version: 2, action: 'accept' }, staff, 403);
    await action(s, p, pkg, 'disburse'); const paid = await recover(p, false, true);
    const posted = await facts(page); expect(posted.balance_minor).toBe(25001); expect(identity(posted)).toEqual(identity(s.before));
    const record = await json(p, `/sis/aid/packages/${id}/`); expect(record.definition.lines.map(l => l.fund.liability.id)).toEqual([s.ids.grant_liability, s.ids.second_grant_liability]);
    const disbursed = await ownerRecord(s, page, pkg, 'disbursed');
    expect(disbursed.definition.disbursed_on).toBeTruthy();
    await expect(body(page)).toContainText(`Applied to the term account on ${disbursed.definition.disbursed_on}`);
    const account = `/sis/accounts/${s.before.account_id}/`, statement = await json(p, account);
    const entries = statement.entries.filter(e => e.aid_package_id === id); expect(entries).toHaveLength(2);
    for (const entry of entries) await json(p, account + `entries/${entry.operation_id}/reverse/review/`, { position: statement.position, currency: 'USD', reason }, staff, 409);
    expect(await facts(page)).toEqual(posted); await action(s, p, pkg, 'return'); const returned = await recover(p);
    expect((await facts(page)).balance_minor).toBe(40001);
    const finalRecord = await ownerRecord(s, page, pkg, 'returned');
    expect(finalRecord.history.map(h => h.status)).toEqual(['offered', 'accepted', 'disbursed', 'returned']);
    expect(finalRecord.definition.returned_on).toBeTruthy();
    await expect(body(page)).toContainText(`Returned on ${finalRecord.definition.returned_on}`);
    const replacement = await offer(s, 'Fictional later declined package', false);
    // The offer awaiting the student's decision is a dated next step until it is answered.
    const steps = page.locator('.campus-next-steps'); await page.goto('/portal/student/');
    const pending = steps.locator('ol > li').filter({ hasText: 'Accept or decline your aid offer “Fictional later declined package”' });
    await expect(pending).toContainText('Due Aug 31, 2026'); await expect(pending.getByRole('link', { name: 'Go to Accounts', exact: true })).toHaveAttribute('href', '/portal/student/accounts/');
    await action(s, page, replacement, 'decline', true); const declined = await recover(page, true);
    await page.goto('/portal/student/'); await expect(steps.getByRole('heading', { name: 'Next steps', exact: true })).toBeVisible();
    await expect(steps).not.toContainText('Fictional later declined package');
    const final = await facts(page); expect(identity(final)).toEqual(identity(s.before)); expect(final.balance_minor).toBe(40001);
    await originals(s, page, [s.first, s.second, republished, pkg, accepted, paid, returned, replacement, declined], final);
    expect((await post(page, paid.path, paid.command)).status()).toBe(403);
    expect((await post(p, returned.path, returned.command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(`/portal/api/aid/packages/${id}/`, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await facts(page)).toEqual(final);
});
test('a competing payment and independent disbursement or award-duty loss require fresh grant work without proxy acceptance or partial money effects', async ({ page }) => {
    test.setTimeout(240000); const s = await setup(page), p = s.office, pkg = await offer(s, 'Fictional current funding package');
    await action(s, page, pkg, 'accept', true); const accepted = await recover(page, true); await action(s, p, pkg, 'disburse');
    const account = `/sis/accounts/${s.before.account_id}/`, current = await json(p, account);
    const paymentReview = await json(p, account + 'entries/review/', { type: 'payment', amount_minor: 1000, currency: 'USD', position: current.position, reason });
    const payment = { review_token: paymentReview.review_token }; await json(p, account + 'entries/commit/', payment); const competing = await facts(page);
    await button(p, 'Confirm reviewed aid decision').click(); await expect(button(p, 'Confirm reviewed aid decision')).toBeDisabled(); expect(await facts(page)).toEqual(competing);
    await button(p, 'Refresh aid details').click(); await expect(button(p, 'Review aid decision')).toBeEnabled();
    await expect(body(p).getByLabel('Funding verification reference', { exact: true })).toHaveValue(reference);
    await expect(body(p).getByLabel('I verified institutional eligibility, award conditions and available funding', { exact: true })).toBeChecked();
    await button(p, 'Review aid decision').click(); await expect(button(p, 'Confirm reviewed aid decision')).toBeVisible(); await page.request.post('/fixture/grant-authority/');
    await button(p, 'Confirm reviewed aid decision').click(); await expect(body(p)).toContainText('Private workflow details have been cleared'); expect(await facts(page)).toEqual(competing);
    await page.request.post('/fixture/grant-authority/?restore=1'); await action(s, p, pkg, 'disburse'); const paid = await recover(p, false, true); expect((await facts(page)).balance_minor).toBe(24001);
    await page.request.post('/fixture/grant-authority/?kind=read'); await button(p, 'Back to aid packages').click(); await expect(body(p)).toContainText('Private workflow details have been cleared');
    await page.request.post('/fixture/grant-authority/?kind=read&restore=1'); await action(s, p, pkg, 'return'); const returned = await recover(p);
    const next = await offer(s, 'Fictional separately withdrawn package', false); await action(s, page, next, 'accept', true); const nextAccepted = await recover(page, true);
    await action(s, p, next, 'cancel'); const beforeCancel = await facts(page); await page.request.post('/fixture/grant-authority/?kind=award');
    await button(p, 'Confirm reviewed aid decision').click(); await expect(body(p)).toContainText('Private workflow details have been cleared'); expect(await facts(page)).toEqual(beforeCancel);
    await page.request.post('/fixture/grant-authority/?kind=award&restore=1'); await action(s, p, next, 'cancel'); const cancelled = await recover(p);
    expect((await ownerRecord(s, page, next, 'cancelled')).history.map(h => h.status)).toEqual(['offered', 'accepted', 'cancelled']);
    const final = await facts(page); expect(final.balance_minor).toBe(39001); expect(identity(final)).toEqual(identity(s.before));
    await originals(s, page, [s.first, s.second, pkg, accepted, paid, returned, next, nextAccepted, cancelled], final);
    await json(p, account + 'entries/commit/', payment); expect(await facts(page)).toEqual(final);
});

test('the current student restriction follows staff through a grant offer, package and withdrawal review', async ({ page }) => {
    test.setTimeout(180000);
    const s = await setup(page), office = s.office;
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice', exact: true });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const reads = [];
    office.on('request', request => {
        const path = new URL(request.url()).pathname;
        if (path.endsWith('/directory-privacy/')) reads.push(path);
    });
    const notice = office.getByRole('region', { name: 'Student directory privacy', exact: true });
    const verify = () => expect(notice).toContainText('FERPA directory restriction recorded');
    await aid(s);
    await verify();
    await button(office, 'Offer an aid package').click();
    await verify();
    const pkg = await offer(s, 'Fictional grant privacy verification', false);
    const before = await facts(page);
    await show(s, office, pkg);
    await verify();
    await button(office, 'Withdraw this offer').click();
    await body(office).getByLabel('Private staff reason', { exact: true }).fill(reason);
    await button(office, 'Review aid decision').click();
    await expect(button(office, 'Confirm reviewed aid decision')).toBeVisible();
    await verify();
    expect(reads.length).toBeGreaterThanOrEqual(4);
    expect([...new Set(reads)]).toEqual(['/sis/students/' + s.ids.student + '/directory-privacy/']);
    expect(await facts(page)).toEqual(before);
});

test('staff and owner recover original grant decisions after a return and tab closure without another confirmation', async ({ page }) => {
    test.setTimeout(240000);
    const s = await setup(page), pkg = await offer(s, 'Fictional retained aid receipt');
    const account = s.before.account_id;
    async function interrupted(view, owner) {
        const base = (owner ? '/portal/api' : '/sis') + '/aid/';
        const operation = await body(view).locator('[data-aid-reference]').textContent();
        const path = base + 'accounts/' + account + '/receipt/';
        const data = { operation_id: operation };
        expect(await json(view, path, data, owner ? {} : staff)).toEqual({ receipt: null });
        let count = 0;
        await view.route('**' + base + 'confirm/', async route => {
            count++;
            expect((await route.fetch()).status()).toBe(200);
            await route.abort('failed');
        });
        await button(view, 'Confirm reviewed aid decision').click();
        const check = button(view, 'Check recorded aid decision');
        await expect(check).toBeVisible();
        const accepted = await facts(page);
        await view.route('**' + path, route => route.fulfill({ status: 503, json: {} }), { times: 1 });
        await check.press('Enter');
        await expect(body(view)).toContainText('This decision could not be verified');
        await expect(button(view, 'Refresh aid details')).toBeDisabled();
        await check.press('Enter');
        await expect(check).toHaveCount(0);
        expect(count).toBe(1);
        expect(await facts(page)).toEqual(accepted);
        await view.unroute('**' + base + 'confirm/');
        return { path, data, operation };
    }
    await action(s, page, pkg, 'accept', true);
    const accepted = await interrupted(page, true);
    await action(s, s.office, pkg, 'disburse');
    const paid = await interrupted(s.office, false);
    await action(s, s.office, pkg, 'return');
    await recover(s.office);
    const after = await facts(page);
    expect(after.balance_minor).toBe(s.before.balance_minor);
    await s.office.close();
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    await aid({ ...s, office });
    async function lookup(view, operation, message) {
        const root = body(view);
        await root.locator('summary').filter({ hasText: 'Find aid decision receipt' }).click();
        await root.getByLabel('Aid decision reference', { exact: true }).fill(operation.toLowerCase());
        await button(view, 'Find aid decision receipt').press('Enter');
        const card = root.locator('section').filter({ hasText: 'Original aid decision' });
        await expect(card).toBeFocused();
        await expect(card).toContainText(message);
        await expect(card).toContainText(operation);
        await expect(card.getByRole('heading', { name: 'Current package status', exact: true })
            .locator('xpath=following-sibling::p[1]')).toContainText('Aid returned to the award source');
        await expect(card).not.toContainText(reason);
    }
    await lookup(office, paid.operation, 'Aid applied to the term account');
    const portal = await page.context().newPage();
    await portal.goto('/portal/student/accounts/');
    await portal.getByRole('button', { name: 'Institutional financial aid', exact: true }).click();
    await lookup(portal, accepted.operation, 'Student accepted the offer');
    await expect(body(portal)).toContainText('Returned to the award source');
    expect(await json(portal, accepted.path, paid.data, {})).toEqual({ receipt: null });
    expect(await json(office, paid.path, accepted.data)).toEqual({ receipt: null });
    expect((await post(portal, accepted.path, accepted.data, { 'X-Fictional-Outsider': '1' })).status()).toBe(403);
    expect((await post(office, paid.path, paid.data, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    await office.request.post('/fixture/grant-authority/');
    expect((await post(office, paid.path, paid.data, staff)).status()).toBe(403);
    await portal.route('**' + accepted.path, async route => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        const data = await response.json();
        data.receipt.current.id = '00000000000000000000000099';
        await route.fulfill({ response, json: data });
    }, { times: 1 });
    await button(portal, 'Find aid decision receipt').press('Enter');
    await expect(body(portal)).not.toContainText('Original aid decision');
    expect(await facts(page)).toEqual(after);
});

test('the original grant publication survives a lost reply, changed liability and staff tab closure', async ({ page }) => {
    test.setTimeout(180000);
    const s = await setup(page);
    const p = s.office;
    await aid(s);
    await button(p, 'Institutional award types').click();
    const row = body(p).locator('section.card').filter({ has: p.getByRole('heading', { name: s.first.name, exact: true }) });
    await row.getByRole('button', { name: 'Revise award type', exact: true }).click();
    await body(p).getByLabel('Award type name', { exact: true }).fill('Fictional revised publication');
    await button(p, 'Load liability accounts').click();
    await body(p).getByLabel('Award liability account', { exact: true }).selectOption(s.ids.second_grant_liability);
    await body(p).getByLabel('Private staff reason', { exact: true }).fill(reason);
    await button(p, 'Review aid decision').click();
    const operation = await body(p).locator('[data-aid-reference]').textContent();
    const path = '/sis/aid/funds/receipt/';
    const proof = { operation_id: operation };
    expect(await json(p, path, proof)).toEqual({ receipt: null });
    let count = 0;
    await p.route('**/sis/aid/confirm/', async route => {
        count++;
        expect((await route.fetch()).status()).toBe(200);
        await route.abort('failed');
    });
    await button(p, 'Confirm reviewed aid decision').click();
    await button(p, 'Check recorded award publication').press('Enter');
    await expect(body(p).getByRole('heading', { name: 'Fictional revised publication' })).toBeVisible();
    expect(count).toBe(1);
    const recorded = await facts(page);
    expect((await json(p, path, proof)).receipt.definition.liability.id).toBe(s.ids.second_grant_liability);
    expect((await post(page, path, proof)).status()).toBe(403);
    expect((await post(p, path, proof, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    await p.close();
    s.office = await page.context().newPage();
    await s.office.setExtraHTTPHeaders(staff);
    await aid(s);
    await button(s.office, 'Institutional award types').click();
    const finder = body(s.office).locator('details').filter({ hasText: 'Find award publication receipt' });
    await finder.locator('summary').press('Enter');
    await finder.getByLabel('Award publication reference').fill(s.first.operation.toLowerCase());
    const response = s.office.waitForResponse(r => new URL(r.url()).pathname === path);
    await button(s.office, 'Find award publication receipt').press('Enter');
    const receipt = (await (await response).json()).receipt;
    expect(receipt.definition.liability.id).toBe(s.ids.grant_liability);
    await expect(finder).toContainText(s.first.name);
    await expect(finder).toContainText('Publication version 1');
    await expect(finder).not.toContainText(reason);
    await expect(finder).not.toContainText('Fictional revised publication');
    expect(await facts(page)).toEqual(recorded);
});
