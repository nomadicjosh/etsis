const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const notice = page => page.getByRole('region', { name: 'Student directory privacy', exact: true });
const choice = page => page.getByRole('region', { name: 'Your directory-information choice', exact: true });
const commandData = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));

test('an owner restriction follows independent registrar grade approval, uncertain retry and later rescission', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        if (response.status() >= 500) errors.push(`${response.status()} ${new URL(response.url()).pathname}`);
    });
    const ids = await start(page, '?grade_correction=1');
    const base = `/sis/grade-changes/${ids.grade_request}/`;
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: /^View unofficial record ·/ }).click();
    await expect(page.getByRole('dialog').getByRole('cell', { name: 'B', exact: true })).toBeVisible();
    const before = await facts(page);
    await page.goto('/portal/student/profile/');
    await choice(page).getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice(page).getByRole('checkbox').check();
    const electionPost = page.waitForRequest(request => request.method() === 'POST'
        && new URL(request.url()).pathname === '/portal/api/directory-privacy/');
    await choice(page).getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    const election = commandData(await electionPost);
    await expect(choice(page)).toContainText('Your online directory-information restriction is recorded.');
    const restricted = await facts(page);
    expect(restricted.events).toBeGreaterThan(before.events);
    expect(restricted).toMatchObject({ enrollment_id: before.enrollment_id, credit_id: before.credit_id,
        financial_digest: before.financial_digest, balance_minor: 10000, student_credits: 1 });
    const denied = await post(page, `${base}review/`, { outcome: 'approved', reason: 'Fictional owner cannot approve.' });
    expect(denied.status()).toBe(403);
    expect(await facts(page)).toEqual(restricted);

    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.getByRole('button', { name: 'Review requested grade corrections', exact: true }).click();
    await expect(notice(page)).toHaveCount(0);
    const check = page.getByRole('button', { name: /^Check directory privacy for / });
    await check.press('Enter');
    await expect(notice(page)).toContainText('Fictional Browser Student');
    await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    const close = page.getByRole('button', { name: 'Close privacy notice' });
    await close.press('Enter');
    await expect(check).toBeFocused();
    await page.getByRole('button', { name: 'Review request', exact: true }).click();
    await expect(notice(page)).toContainText('Fictional Browser Student');
    await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    await page.getByRole('textbox', { name: 'Reason for decision', exact: true })
        .fill('Fictional independent registrar verification of corrected marking.');
    const reviewReply = page.waitForResponse(response => new URL(response.url()).pathname === `${base}review/`);
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    const review = await (await reviewReply).json();
    expect(review).toMatchObject({ request_id: ids.grade_request, student_id: ids.student, outcome: 'approved' });
    await expect(page.getByRole('button', { name: 'Confirm decision', exact: true })).toBeEnabled();
    await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    await page.setViewportSize({ width: 320, height: 900 });
    const scan = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);

    let accepted = null;
    await page.route(`**${base}commit/`, async route => {
        const result = await route.fetch();
        expect(result.status()).toBe(200);
        accepted = await result.json();
        await route.abort('failed');
    });
    await page.getByRole('button', { name: 'Confirm decision', exact: true }).click();
    await expect.poll(() => accepted !== null).toBe(true);
    await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    await expect(page.getByRole('button', { name: 'Change review', exact: true })).toBeDisabled();
    await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    const corrected = await facts(page);
    expect(corrected.events).toBeGreaterThan(restricted.events);
    expect(corrected).toMatchObject({ enrollment_id: before.enrollment_id, credit_id: before.credit_id,
        financial_digest: before.financial_digest, balance_minor: 10000, student_credits: 1 });
    await page.unroute(`**${base}commit/`);
    await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Grade corrections');
    await expect(page.getByRole('button', { name: 'Review request', exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(corrected);
    const resolved = await page.request.get(base, { headers: staff });
    expect(resolved.status()).toBe(200);
    expect(await resolved.json()).toMatchObject({ student_id: ids.student, status: 'approved', grade: { code: 'A' } });

    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: /^View unofficial record ·/ }).click();
    await expect(page.getByRole('dialog').getByRole('cell', { name: 'A', exact: true })).toBeVisible();
    await page.goto('/portal/student/profile/');
    await expect(choice(page)).toContainText('Your online directory-information restriction is recorded.');
    await choice(page).getByRole('button', { name: 'Rescind my online request', exact: true }).click();
    await choice(page).getByRole('checkbox').check();
    await choice(page).getByRole('button', { name: 'Confirm rescission of my online request', exact: true }).click();
    await expect(choice(page)).toContainText('You rescinded your online directory-information restriction.');
    const rescinded = await facts(page);
    expect(rescinded.events).toBeGreaterThan(corrected.events);
    const oldElection = await post(page, '/portal/api/directory-privacy/', election);
    expect(oldElection.status()).toBe(200);
    const oldApproval = await post(page, `${base}commit/`, { review_token: review.review_token }, staff);
    expect(oldApproval.status()).toBe(200);
    expect(await oldApproval.json()).toEqual(accepted);
    expect(await facts(page)).toEqual(rescinded);
    const current = await page.request.get('/portal/api/directory-privacy/');
    expect((await current.json()).choice).toBe('rescinded');
    const privacy = await page.request.get(`/sis/students/${ids.student}/directory-privacy/`, { headers: staff });
    expect((await privacy.json()).status).toBe('none_recorded');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});

async function privacyRpc(page,path,data,headers = staff,expected = 200) {
    const response = data === undefined ? await page.request.get(path,{headers}) : await post(page,path,data,headers);
    expect(response.status(),path).toBe(expected);expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();return response.json();
}
function onlineFields(view,action) {
    return Object.fromEntries(['person_id','student_id','operation_id','identity_version','version','legacy_revision']
        .map(key => [key,view[key]]).concat([['action',action],['confirmed',true]]));
}
async function onlineDecision(page,action) {
    const view = await privacyRpc(page,'/portal/api/directory-privacy/',undefined,{}), command = onlineFields(view,action);
    return {command,receipt:await privacyRpc(page,'/portal/api/directory-privacy/',command,{})};
}
async function receivedDecision(page,base,action,method = 'paper') {
    const context = await privacyRpc(page,base);
    const command = Object.fromEntries(['person_id','student_id','identity_version','version','operation_id','revision'].map(key => [key,context[key]]));
    Object.assign(command,{action,received_on:action === 'voided' ? null : context.today,
        target_operation_id:action === 'voided' ? context.external.operation_id : null,method,
        evidence_reference:'Fictional private retained privacy evidence.',policy_reference:'Fictional institutional directory policy.',
        reason:'Fictional separately verified received privacy decision.',verified:true});
    const review = await privacyRpc(page,base + 'review/',command), instruction = {...review.command,review_token:review.review_token};
    return {command:instruction,receipt:await privacyRpc(page,base + 'confirm/',instruction)};
}
async function privacyOffice(page) {
    const office = await page.context().newPage();await office.setExtraHTTPHeaders(staff);
    await office.goto('/admin/workspace/students/');await office.locator('#directory-search').fill('Fictional');await office.locator('#directory-search').press('Enter');
    await office.getByRole('button',{name:'Fictional Browser Student',exact:true}).click();
    const loaded = office.waitForResponse(r => new URL(r.url()).pathname.endsWith('/directory-privacy/received/'));
    await office.getByRole('button',{name:'Received directory requests',exact:true}).click();const response = await loaded;
    expect(response.status()).toBe(200);
    await expect(office.locator('#record-drawer').getByRole('combobox',{name:'Receipt action',exact:true})).toBeVisible();return office;
}
async function receivedReview(page,action) {
    const panel = page.locator('#record-drawer');await panel.getByRole('combobox',{name:'Receipt action',exact:true}).selectOption(action);
    await panel.getByLabel('Private evidence reference',{exact:true}).fill('Fictional retained browser evidence.');
    await panel.getByLabel('Institutional policy reference',{exact:true}).fill('Fictional browser privacy policy.');
    await panel.getByLabel('Reason for recording or correcting this receipt',{exact:true}).fill('Fictional verified browser privacy decision.');
    await panel.getByRole('checkbox').check();await panel.getByRole('button',{name:'Review received record',exact:true}).click();
    await expect(panel.getByRole('button',{name:'Confirm received record',exact:true})).toBeVisible();
}
function unchangedAcademicAndAccount(after,before) {
    expect(after).toMatchObject({enrollment_id:before.enrollment_id,credit_id:before.credit_id,
        financial_digest:before.financial_digest,balance_minor:before.balance_minor,student_credits:before.student_credits});
}
test('owner privacy recovery retains an original request after a later real rescission and separate received restriction',async ({page}) => {
    test.setTimeout(120000);const errors = [];page.on('pageerror',e => errors.push(e.message));
    const ids = await start(page,'?grade_correction=1');await page.goto('/portal/student/profile/');
    const base = `/sis/students/${ids.student}/directory-privacy/received/`, before = await facts(page);
    const external = await receivedDecision(page,base,'requested');await page.reload();
    await expect(choice(page)).toContainText('recorded a request received outside this portal');
    await choice(page).getByRole('button',{name:'Request directory restriction',exact:true}).click();await choice(page).getByRole('checkbox').check();
    let command,receipt,later,interrupted = false,attempts = 0;
    await page.route('**/portal/api/directory-privacy/',async route => {
        if (route.request().method() === 'POST') {
            const data = commandData(route.request());if (++attempts === 1) {
                command = data;const response = await route.fetch();expect(response.status()).toBe(200);receipt = await response.json();
                later = await onlineDecision(page,'rescinded');interrupted = true;return route.fulfill({response});
            }
            expect(data).toEqual(command);return route.continue();
        }
        if (interrupted) {interrupted = false;return route.fulfill({status:409,json:{error:'Fictional current-read interruption.'}});}
        return route.continue();
    });
    await choice(page).getByRole('button',{name:'Confirm directory restriction',exact:true}).click();const retry = choice(page).getByRole('button',{name:'Retry original request',exact:true});
    await expect(retry).toBeEnabled();await expect(choice(page).getByRole('button',{name:'Refresh privacy status',exact:true})).toBeDisabled();
    const url = page.url();await page.getByRole('navigation',{name:'Campus services'}).getByRole('link',{name:'Applications',exact:true}).click();expect(page.url()).toBe(url);
    const recorded = await facts(page);
    const receiptPath = '/portal/api/directory-privacy/receipts/' + command.operation_id + '/';
    await page.route('**' + receiptPath, route => route.fulfill({ status:503, json:{} }), { times:1 });
    const check = choice(page).getByRole('button',{name:'Check saved online privacy choice',exact:true});
    await check.press('Enter');await expect(choice(page).getByRole('alert')).toContainText('Could not read a saved online choice');
    await expect(retry).toBeEnabled();await check.press('Enter');
    await expect(choice(page).getByRole('heading',{name:'Saved online privacy choice',exact:true})).toBeFocused();
    await expect(choice(page)).toContainText('This decision recorded your online restriction request');
    await expect(choice(page)).not.toContainText('You rescinded your online');
    expect(attempts).toBe(1);expect(await facts(page)).toEqual(recorded);
    await choice(page).getByRole('button',{name:'Refresh privacy status',exact:true}).click();
    await expect(choice(page)).toContainText('You rescinded your online');
    await expect(choice(page)).toContainText('recorded a request received outside this portal');
    await page.reload();
    await choice(page).getByRole('button',{name:'Find your saved online privacy choice',exact:true}).click();
    const reference = choice(page).getByRole('textbox',{name:'Online privacy choice reference',exact:true});
    await reference.fill(external.receipt.operation_id);await reference.press('Enter');
    await expect(choice(page).getByRole('alert')).toContainText('Could not read a saved online choice');
    await reference.fill(later.command.operation_id);await reference.press('Enter');
    await expect(choice(page).getByRole('heading',{name:'Saved online privacy choice',exact:true})).toBeFocused();
    await expect(choice(page)).toContainText('This decision recorded the rescission of your online request');
    expect(await privacyRpc(page,receiptPath,undefined,{})).toEqual(receipt);
    await privacyRpc(page,receiptPath,undefined,{'X-Fictional-Outsider':'1'},403);
    expect(attempts).toBe(1);expect(await facts(page)).toEqual(recorded);
    expect(await privacyRpc(page,'/portal/api/directory-privacy/',command,{})).toEqual(receipt);
    expect(await privacyRpc(page,'/portal/api/directory-privacy/',later.command,{})).toEqual(later.receipt);
    expect((await privacyRpc(page,base)).external.operation_id).toBe(external.receipt.operation_id);
    expect((await privacyRpc(page,`/sis/students/${ids.student}/directory-privacy/`)).status).toBe('restricted');
    await privacyRpc(page,'/portal/api/directory-privacy/',command,{'X-CSRF-Token':''},403);
    await privacyRpc(page,'/portal/api/directory-privacy/',undefined,{'X-Fictional-Outsider':'1'},403);
    unchangedAcademicAndAccount(await facts(page),before);await page.goto('/portal/student/transcripts/');
    await page.getByRole('button',{name:/^View unofficial record ·/}).click();await expect(page.getByRole('dialog').getByRole('cell',{name:'B',exact:true})).toBeVisible();expect(errors).toEqual([]);
});
test('received rescission recovery preserves a later actual void, then clears revoked duty after a separate accepted correction',async ({page}) => {
    test.setTimeout(150000);const errors = [];page.on('pageerror',e => errors.push(e.message));
    const ids = await start(page,'?grade_correction=1');await page.goto('/portal/student/profile/');const before = await facts(page);
    const base = `/sis/students/${ids.student}/directory-privacy/received/`, requested = await receivedDecision(page,base,'requested');await onlineDecision(page,'requested');
    const office = await privacyOffice(page);office.on('pageerror',e => errors.push(e.message));await receivedReview(office,'rescinded');
    let original,receipt,voided,onlineRescission,interrupt = false,attempts = 0;
    await office.route(`**${base}confirm/`,async route => {
        const data = commandData(route.request());if (++attempts === 1) {
            original = data;const response = await route.fetch();expect(response.status()).toBe(200);receipt = await response.json();
            voided = await receivedDecision(office,base,'voided');onlineRescission = await onlineDecision(page,'rescinded');interrupt = true;return route.fulfill({response});
        }
        expect(data).toEqual(original);return route.continue();
    });
    await office.route(`**${base}`,async route => {
        if (interrupt) {interrupt = false;return route.fulfill({status:409,json:{error:'Fictional received-current-read interruption.'}});}
        return route.continue();
    });
    await office.getByRole('button',{name:'Confirm received record',exact:true}).click();const retry = office.getByRole('button',{name:'Retry original request',exact:true});await expect(retry).toBeEnabled();
    await office.keyboard.press('Escape');await office.getByRole('button',{name:'Close record',exact:true}).click();await expect(office.locator('#record-drawer')).toBeVisible();
    const recorded = await facts(page), drawer = office.locator('#drawer-body');
    const receiptPath = base + 'receipts/' + original.operation_id + '/';
    await office.route('**' + receiptPath, route => route.fulfill({status:503,json:{}}), {times:1});
    const check = drawer.getByRole('button',{name:'Check saved received privacy decision',exact:true});
    await check.press('Enter');
    await expect(drawer.getByRole('alert')).toContainText('Could not read a saved received decision');
    await expect(retry).toBeEnabled();
    await check.press('Enter');
    await expect(drawer.getByRole('heading',{name:'Saved received privacy decision',exact:true})).toBeFocused();
    await expect(drawer).toContainText('Received rescission recorded');
    await expect(drawer).not.toContainText(original.reason);
    expect(attempts).toBe(1);
    await drawer.getByRole('button',{name:'Read current received privacy record',exact:true}).click();
    await expect(drawer).toContainText('Received directory restriction is recorded.');
    expect(await privacyRpc(office,base + 'confirm/',original)).toEqual(receipt);expect(await privacyRpc(office,base + 'confirm/',voided.command)).toEqual(voided.receipt);
    expect((await privacyRpc(office,base)).external.operation_id).toBe(requested.receipt.operation_id);expect(await facts(page)).toEqual(recorded);
    await office.unroute(`**${base}confirm/`);
    const fresh = await privacyOffice(page), freshDrawer = fresh.locator('#drawer-body');
    await freshDrawer.getByRole('button',{name:'Find saved received privacy decision',exact:true}).click();
    const reference = freshDrawer.getByRole('textbox',{name:'Received privacy decision reference',exact:true});
    await reference.fill(voided.receipt.operation_id);await reference.press('Enter');
    await expect(freshDrawer.getByRole('heading',{name:'Saved received privacy decision',exact:true})).toBeFocused();
    const voidReceipt = await privacyRpc(fresh,base + 'receipts/' + voided.receipt.operation_id + '/');
    expect(voidReceipt).toEqual({...voided.receipt,received_on:null,method:voided.command.method});
    await privacyRpc(fresh,base + 'receipts/' + onlineRescission.command.operation_id + '/',undefined,staff,404);
    await privacyRpc(page,receiptPath,undefined,{},403);
    expect(await facts(page)).toEqual(recorded);
    await receivedReview(office,'voided');let finalCommand,finalReceipt;
    await office.route(`**${base}confirm/`,async route => {
        finalCommand = commandData(route.request());const response = await route.fetch();expect(response.status()).toBe(200);finalReceipt = await response.json();
        expect((await office.request.post('/fixture/profile-authority/')).status()).toBe(200);return route.fulfill({response});
    });
    await office.getByRole('button',{name:'Confirm received record',exact:true}).click();await expect(office.locator('#record-drawer')).toContainText('no longer available');
    await expect(office.getByLabel('Private evidence reference',{exact:true})).toHaveCount(0);await expect(notice(office)).not.toContainText('Fictional Browser Student');
    const final = await facts(page);unchangedAcademicAndAccount(final,before);
    const owner = await privacyRpc(page,'/portal/api/directory-privacy/',undefined,{});expect(owner).toMatchObject({choice:'rescinded',external_status:'none_recorded'});
    await privacyRpc(office,base + 'confirm/',finalCommand,staff,403);await privacyRpc(office,receiptPath,undefined,staff,403);expect(await facts(page)).toEqual(final);
    expect((await office.request.post('/fixture/profile-authority/?restore=1')).status()).toBe(200);
    expect(await privacyRpc(office,base + 'confirm/',finalCommand)).toEqual(finalReceipt);expect(await facts(page)).toEqual(final);expect(errors).toEqual([]);
});

test('an observed legacy directory row still needs review after another hold and an online rescission', async ({ page }) => {
    test.setTimeout(120000);
    const ids = await start(page, '?grade_correction=1&legacy_directory=1');
    const before = await facts(page);
    await page.goto('/portal/student/profile/');
    const earlier = 'An earlier directory record needs review';
    await expect(choice(page)).toContainText(earlier);
    const status = async () => (await privacyRpc(page, '/sis/students/' + ids.student + '/directory-privacy/')).status;
    expect(await status()).toBe('needs_review');
    for (const [action, confirm, expected] of [
        ['Request directory restriction', 'Confirm directory restriction', 'restricted'],
        ['Rescind my online request', 'Confirm rescission of my online request', 'needs_review'],
    ]) {
        await choice(page).getByRole('button', { name: action, exact: true }).click();
        await choice(page).getByRole('checkbox').check();
        await choice(page).getByRole('button', { name: confirm, exact: true }).click();
        await expect(choice(page).getByRole('button', { name: confirm, exact: true })).toHaveCount(0);
        await expect(choice(page)).toContainText(earlier);
        expect(await status()).toBe(expected);
    }
    const after = await facts(page);
    expect(after.events).toBe(before.events + 2);
    const office = await privacyOffice(page);
    await expect(notice(office)).toContainText('FERPA-coded restriction needs history review');
    await expect(office.locator('#drawer-body')).toContainText('An earlier entry has no verified placement decision');
    await expect(office.locator('#drawer-body')).not.toContainText('Fictional independent decision');
    expect(await facts(page)).toEqual(after);
    const receivedBase = `/sis/students/${ids.student}/directory-privacy/received/`;
    const verified = await receivedDecision(office, receivedBase, 'requested', 'institution_record');
    expect(await privacyRpc(office, receivedBase)).toMatchObject({
        legacy_review_required: true,
        external: { operation_id: verified.receipt.operation_id, action: 'requested', method: 'institution_record' },
    });
    expect(await status()).toBe('restricted');
    const rescinded = await receivedDecision(office, receivedBase, 'rescinded', 'institution_record');
    expect(rescinded.receipt.action).toBe('rescinded');
    expect(await status()).toBe('needs_review');
    expect(await privacyRpc(office, receivedBase + 'confirm/', verified.command)).toEqual(verified.receipt);
    unchangedAcademicAndAccount(await facts(page), before);
});

test('the person workspace and contact editor verify the linked student before showing a privacy notice', async ({ page }) => {
    test.setTimeout(90000);
    const ids = await start(page, '?identity=1');
    await page.goto('/portal/student/profile/');
    await onlineDecision(page, 'requested');
    const before = await facts(page);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    const path = `/sis/students/${ids.student}/directory-privacy/`;
    const expected = path + '?person_id=' + ids.person;
    const wrong = '0'.repeat(26);
    const denied = await office.request.get(path + '?person_id=' + wrong, { headers: { ...staff, Accept: 'application/json' } });
    expect(denied.status()).toBe(403);
    expect(denied.headers()['cache-control']).toContain('no-store');
    const reads = [];
    office.on('request', req => {
        const url = new URL(req.url());
        if (url.pathname.endsWith('/directory-privacy/')) reads.push(url.pathname + url.search);
    });
    await office.goto('/admin/workspace/people/');
    await office.locator('#directory-search').fill('Fictional');
    await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await expect(notice(office)).toContainText('FERPA directory restriction recorded');
    await office.getByRole('button', { name: 'Contact information', exact: true }).click();
    await expect(notice(office)).toContainText('FERPA directory restriction recorded');
    const phone = office.getByLabel('Phone number', { exact: true });
    await phone.fill('5550105555');
    await office.route('**/directory-privacy/**', async route => {
        const response = await route.fetch();
        await route.fulfill({ json: { ...await response.json(), person_id: wrong, name: 'Fictional unrelated name' } });
    }, { times: 1 });
    const refresh = notice(office).getByRole('button', { name: 'Refresh privacy status', exact: true });
    await refresh.press('Enter');
    await expect(notice(office)).toContainText('Privacy status is unavailable');
    await expect(notice(office)).not.toContainText('Fictional');
    await expect(notice(office).getByRole('button', { name: 'Received directory requests' })).toBeDisabled();
    await onlineDecision(page, 'rescinded');
    const after = await facts(page);
    await refresh.press('Space');
    await expect(notice(office)).toContainText('No current FERPA directory restriction is recorded');
    await expect(phone).toHaveValue('5550105555');
    expect(reads).toEqual(Array(4).fill(expected));
    expect(await facts(page)).toEqual(after);
    expect(after.financial_digest).toBe(before.financial_digest);
});

test('staff reconcile fictional legacy directory evidence without changing the hold or academic facts', async ({ page }) => {
    const ids = await start(page, '?grade_correction=1&legacy_directory=1');
    const before = await facts(page);
    const base = `/sis/students/${ids.student}/directory-privacy/received/`;
    const office = await privacyOffice(page);
    const panel = office.locator('#record-drawer');
    const initial = await privacyRpc(office, base);
    expect(initial.legacy_restriction_ids).toHaveLength(1);
    const [restriction] = initial.legacy_restriction_ids;
    expect(initial.legacy_restriction_dates[restriction]).toEqual({ starts_on: '2026-08-01', ends_on: '2026-08-09' });
    await expect(panel.getByRole('option', { name: '2026-08-01 through 2026-08-09 · ' + restriction, exact: true })).toHaveCount(1);
    await panel.getByRole('combobox', { name: 'Receipt action', exact: true }).selectOption('hold_verified');
    await panel.getByRole('combobox', { name: 'Legacy restriction reference', exact: true }).selectOption(restriction);
    await receivedReview(office, 'hold_verified');
    const accessibility = await new AxeBuilder({ page: office }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);
    const confirmed = office.waitForResponse('**' + base + 'confirm/');
    await panel.getByRole('button', { name: 'Confirm received record', exact: true }).press('Enter');
    const confirmation = await confirmed;
    expect(confirmation.status()).toBe(200);
    expect(confirmation.headers()['cache-control']).toContain('no-store');
    const receipt = await confirmation.json();
    expect(receipt).toMatchObject({ action: 'hold_verified', legacy_restriction_id: restriction });
    await expect(panel).toContainText('Legacy hold decision verified');
    await expect(panel).toContainText('No received directory request is currently recorded.');
    const saved = await privacyRpc(office, base + 'receipts/' + receipt.operation_id + '/');
    expect(saved).toMatchObject({ action: 'hold_verified', legacy_restriction_id: restriction });
    expect(saved).not.toHaveProperty('evidence_reference');
    const after = await privacyRpc(office, base);
    expect(after).toMatchObject({ legacy_status: initial.legacy_status, legacy_restriction_ids: [restriction],
        external: null, reviewed_legacy_holds: { [restriction]: initial.today }, pending_legacy_holds: [] });
    await panel.getByRole('combobox', { name: 'Receipt action', exact: true }).selectOption('hold_voided');
    await panel.getByRole('combobox', { name: 'Legacy restriction reference', exact: true }).selectOption(restriction);
    await receivedReview(office, 'hold_voided');
    const voidedRead = office.waitForResponse('**' + base + 'confirm/');
    await panel.getByRole('button', { name: 'Confirm received record', exact: true }).press('Enter');
    expect(await (await voidedRead).json()).toMatchObject({ action: 'hold_voided', legacy_restriction_id: restriction });
    const pending = await privacyRpc(office, base);
    expect(pending).toMatchObject({ legacy_status: initial.legacy_status, external: null, pending_legacy_holds: [restriction] });
    expect(await privacyRpc(office, base + 'receipts/' + receipt.operation_id + '/')).toEqual(saved);
    unchangedAcademicAndAccount(await facts(page), before);
});
