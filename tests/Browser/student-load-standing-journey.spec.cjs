const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const { start, facts, post, register, recoverNoticeAcknowledgment } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
async function json(page, path, data, headers = staff, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } })
        : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
const preserved = value => ({ enrollment: value.enrollment_id, credit: value.credit_id, status: value.enrollment_status,
    balance: value.balance_minor, financial: value.financial_digest, persons: value.persons, students: value.students });
async function officeView(page, action) {
    await page.setExtraHTTPHeaders(staff); await page.goto('/admin/workspace/students/');
    await page.locator('#directory-search').fill('Fictional'); await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(page, action);
}
async function setup(page, { withGrade = true } = {}) {
    const ids = await start(page, '?standing=1'); await page.goto('/portal/student/');
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await office.goto('/admin/workspace/students/');
    const pursuit = (await json(office, `/sis/students/${ids.student}/programs/`, {})).items[0].id;
    const base = `/sis/students/${ids.student}/programs/${pursuit}`;
    const requirements = await json(office, base + '/degree-requirements/review/', { template_id: ids.degree,
        requirements_version_id: ids.requirements_version, pursuit_started_on: '2027-08-20', reason: 'Fictional retained requirements assignment.' });
    await json(office, base + '/degree-requirements/assign/', { review_token: requirements.review_token });
    await register(page); const registered = await facts(page);
    expect(registered).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 });
    const state = { ids, office, pursuit, base, registered };
    if (withGrade) await grade(state, 'A', 0);
    return state;
}
async function grade(state, code, version) {
    const { ids, office, registered } = state, base = `/sis/sections/${ids.section}`;
    const choices = await json(office, `${base}/students/${ids.student}/grade-choices/`, { enrollment_id: registered.enrollment_id });
    const review = await json(office, base + '/final-grades/review/', { student_id: ids.student,
        enrollment_id: registered.enrollment_id, grade_id: choices.items.find(item => item.code === code).id,
        version, initial_only: version === 0, reason: 'Fictional separately verified marking.' });
    await json(office, base + '/final-grades/commit/', { student_id: ids.student, review_token: review.review_token });
}
async function loadReview(office) {
    await officeView(office, 'Enrollment load');
    await office.getByRole('button', { name: 'Review enrollment load', exact: true }).click();
    await office.getByRole('button', { name: /^27\/FA ·/ }).click();
}
async function loadProof(office) {
    await office.getByLabel('Reason for recording load', { exact: true }).fill('Fictional dated load evidence for a separate standing decision.');
    await office.getByRole('button', { name: 'Review load determination', exact: true }).click();
}
async function interrupted(office, path, label, revise) {
    let original, attempts = 0;
    await office.route(path, async route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++attempts === 1) {
            original = data; const response = await route.fetch(); expect(response.status()).toBe(200); return route.abort('failed');
        }
        expect(data).toEqual(original); await route.continue();
    });
    await office.getByRole('button', { name: label, exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retry).toBeEnabled(); await expect(office.getByRole('button', { name: revise, exact: true })).toBeDisabled();
    await retry.click(); await expect(retry).toHaveCount(0); expect(attempts).toBe(2); await office.unroute(path); return original;
}
async function standingReview(office, record, earlier = false) {
    await officeView(office, 'Academic standing');
    await office.getByLabel('Reason for change', { exact: true }).fill('Fictional independently reviewed GPA and selected retained load.');
    await office.getByRole('button', { name: 'Choose recorded load determination', exact: true }).click();
    await office.locator('#drawer-body section').filter({ hasText: '27/FA' })
        .filter({ has: office.getByRole('button', { name: 'Use this posting term', exact: true }) }).last()
        .getByRole('button', { name: 'Use this posting term', exact: true }).click();
    const card = office.locator('#drawer-body section').filter({ has: office.getByRole('button', { name: 'Use this determination', exact: true }) }).filter({ hasText: record }).last();
    await card.getByRole('button', { name: 'Use this determination', exact: true }).click();
    await expect(office.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional independently reviewed GPA and selected retained load.');
    await office.getByRole('button', { name: 'Propose from current GPA', exact: true }).click();
    if (earlier) {
        const start = office.getByLabel('Effective from', { exact: true });
        const preceding = new Date(await start.inputValue());
        preceding.setUTCDate(preceding.getUTCDate() - 1);
        await start.fill(preceding.toISOString().slice(0, 10));
    }
    await office.getByRole('button', { name: 'Review changes', exact: true }).click();
    if (earlier) await expect(office.locator('#drawer-body')).toContainText(
        'This standing period starts before the GPA calculation.'
    );
}
async function notice(page, interrupted = false) {
    await page.goto('/portal/student/progress/');
    await page.locator('#campus-notifications-open').click();
    if (interrupted) await recoverNoticeAcknowledgment(page, 'standing', 'View academic standing', 'Open this pursuit’s standing');
    else await page.getByRole('button', { name: 'View academic standing', exact: true }).click();
    const dialog = page.locator('.workspace-notification-dialog');
    await expect(dialog).toContainText('Fictional good standing');
    expect(await dialog.innerText()).not.toContain('Fictional independently reviewed GPA');
}
async function correctionReview(office, code) {
    await loadReview(office); await office.getByRole('button', { name: `Registered credits · ${code}`, exact: true }).click();
    await office.getByLabel('Corrected registered credits', { exact: true }).fill('1.5');
    await office.getByLabel('Reason and institutional evidence', { exact: true }).fill('Fictional verified registered quantity; award and charge reviewed separately.');
    await office.getByLabel('I verified the institutional registration evidence and understand that awards and charges need separate review.', { exact: true }).check();
    await office.getByRole('button', { name: 'Review registered-credit correction', exact: true }).click();
}

test('recorded load and GPA standing survive registered-credit correction while owner history retains separate earlier evidence', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, base, ids } = state, before = await facts(page);
    await loadReview(office); await expect(office.locator('#drawer-body')).toContainText('3 registered credits · Fictional full time');
    const classification = office.getByText('How your enrollment load is classified', { exact: true });
    await classification.press('Enter');
    await expect(office.locator('#drawer-body')).toContainText('This is the highest band in the current policy.');
    await loadProof(office);
    const first = await interrupted(office, '**/load/record-confirm/', 'Confirm load determination', 'Back to determination editing');
    const loads = await json(office, base + '/load/determinations/', { term_id: ids.term });
    expect(loads.items).toHaveLength(1); const originalLoad = loads.items[0];
    await standingReview(office, originalLoad.id, true);
    await office.setViewportSize({ width: 320, height: 1000 });
    expect((await new AxeBuilder({ page: office }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    const standing = await interrupted(office, '**/standing/commit/', 'Confirm changes', 'Keep editing');
    await notice(page, true); const afterStanding = await facts(page); expect(preserved(afterStanding)).toEqual(preserved(before));
    await correctionReview(office, ids.course_code);
    const credits = await interrupted(office, '**/registered-credits/confirm/', 'Confirm registered-credit correction', 'Revise correction');
    await office.getByRole('button', { name: 'Refresh enrollment load', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('1.5 registered credits · Fictional part time');
    await classification.press('Enter');
    await expect(office.locator('#drawer-body')).toContainText('Your current total is 1.5 credits below that threshold.');
    const afterCredits = await facts(page); expect(preserved(afterCredits)).toEqual(preserved(before));
    const progress = await json(office, base + '/standing/propose/', { load_id: originalLoad.id });
    expect(progress).toMatchObject({ gpa_milli: 4000, gpa_credits_milli: 3000 });
    await loadProof(office); const later = await interrupted(office, '**/load/record-confirm/', 'Confirm load determination', 'Back to determination editing');
    const records = await json(office, base + '/load/determinations/', { term_id: ids.term });
    expect(records.items).toHaveLength(2); expect(records.items.find(item => item.id === originalLoad.id)).toEqual(originalLoad);
    expect(records.items[0]).toMatchObject({ credits_milli: 1500, classification: { code: 'PART' } });
    const ownerLoads = await json(page, `/portal/api/students/${ids.student}/programs/${state.pursuit}/load/determinations/`, { term_id: ids.term }, {});
    expect(ownerLoads.items).toHaveLength(2);
    expect(ownerLoads.items.find(item => item.credits_milli === 3000)).toMatchObject({ classification: { code: 'FULL' } });
    expect(ownerLoads.items.every(item => item.id === undefined)).toBe(true);
    expect(JSON.stringify(ownerLoads)).not.toMatch(/Fictional dated load evidence|enrollment_id|review_token/);
    const history = await json(office, base + '/standing/history/', {});
    expect(history.items[0].proposal.period_id).toBe(standing.proposal.period_id);
    expect(history.items[0].rows.find(row => row.id === standing.proposal.period_id).starts_on
        < history.items[0].proposal.as_of).toBe(true);
    expect(history.items[0].proposal.load).toMatchObject({ record_id: originalLoad.id, credits_milli: 3000, classification: { code: 'FULL' } });
    const current = await facts(page);
    await json(office, base + '/load/record-confirm/', first); await json(office, base + '/load/record-confirm/', later);
    await json(office, base + '/standing/commit/', standing);
    await json(office, `/sis/students/${ids.student}/sections/${ids.section}/enrollments/${current.enrollment_id}/registered-credits/confirm/`, credits);
    expect(await facts(page)).toEqual(current);
    const standingPath = `/portal/student/${ids.student}/programs/${state.pursuit}/standing/`;
    const api = `/portal/api/students/${ids.student}/programs/${state.pursuit}/standing/`;
    const shortcut = page.getByRole('link', { name: 'Open this pursuit’s standing', exact: true });
    await expect(shortcut).toHaveAttribute('href', standingPath);
    const paths = [];
    page.on('request', request => paths.push(new URL(request.url()).pathname));
    let fail = true;
    await page.route(`**${api}`, route => {
        if (!fail) return route.continue();
        fail = false;
        return route.fulfill({ status: 409, json: { error: 'Fictional temporary input failure' } });
    });
    await shortcut.click();
    const content = page.locator('#campus-service-content');
    const refresh = content.getByRole('button', { name: 'Refresh recorded standing', exact: true });
    const progressLink = content.getByRole('link', { name: 'Open Degree progress', exact: true });
    await expect(content.getByRole('alert')).toContainText('could not be loaded');
    await expect(progressLink).toHaveAttribute('href', '/portal/student/progress/');
    await refresh.press('Enter');
    await expect(content).toContainText('Fictional good standing');
    await expect(content).not.toContainText('Fictional independently reviewed GPA');
    expect(paths.filter(path => path === api)).toHaveLength(2);
    expect(paths).not.toContain('/portal/api/me/');
    await page.unroute(`**${api}`);
    await expect(progressLink).toHaveAttribute('href', `/portal/student/progress/#pursuit-${ids.student}-${state.pursuit}`);
    await page.route(`**/portal/api/students/${ids.student}/degree-programs/`, route => route.fulfill({
        status: 409, json: { error: 'Fictional interrupted pursuit list.' },
    }), { times: 1 });
    const beforeReturn = paths.length;
    await progressLink.press('Enter');
    await content.getByRole('button', { name: 'Retry program pursuit read', exact: true }).press('Enter');
    await expect(content.getByRole('button', { name: /^Review progress ·/ })).toBeFocused();
    await expect(page).toHaveURL(/\/portal\/student\/progress\/$/);
    expect(paths.slice(beforeReturn).some(path => path.endsWith('/degree-progress/') || path === api)).toBe(false);
    expect(await facts(page)).toEqual(current);
    await page.goto(standingPath);
    await page.locator('#campus-notifications-open').click();
    await page.getByRole('button', { name: 'View academic standing', exact: true }).click();
    await page.locator('.workspace-notification-dialog').getByRole('button', { name: 'Delete notification', exact: true }).click();
    await expect(shortcut).toHaveCount(0);
    const shell = await page.goto(standingPath);
    expect(shell.headers()['referrer-policy']).toBe('no-referrer');
    await expect(content).toContainText('Fictional good standing');
    expect(await facts(page)).toEqual(current);
    expect((await post(page, api, {}, { 'X-Fictional-Outsider': '1' })).status()).toBe(403);
    expect((await post(page, api, {}, { 'X-CSRF-Token': '' })).status()).toBe(403);
    const source = await json(office, base + '/standing/');
    const clear = await json(office, base + '/standing/review/', {
        revision: source.revision, rows: [], reason: 'Fictional reviewed correction clearing an inapplicable period.',
    });
    await json(office, base + '/standing/commit/', Object.fromEntries(
        ['rows', 'revision', 'reason', 'operation_id', 'review_token', 'historical_evidence', 'proposal'].map(key => [key, clear[key] ?? null])));
    await refresh.press('Enter');
    await expect(content).toContainText('No recorded period covers this date. This does not mean good standing.');
    await expect(content).not.toContainText('Fictional good standing');
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    expect((await new AxeBuilder({ page }).include('#campus-service-content')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    const corrected = await facts(page);
    expect(preserved(corrected)).toEqual(preserved(current));
    await json(office, base + '/standing/commit/', standing);
    expect(await facts(page)).toEqual(corrected);
    const historyDuty = '/fixture/history-check-authority/?duty=audit';
    expect((await page.request.post(historyDuty)).ok()).toBe(true);
    await json(office, base + '/standing/history/', {}, staff, 403);
    await refresh.press('Enter');
    await expect(content).toContainText('No recorded period covers this date.');
    expect((await page.request.post(historyDuty + '&restore=1')).ok()).toBe(true);
    const reopened = await json(office, base + '/standing/history/', {});
    expect(reopened.items[0]).toEqual(history.items[0]);
    expect(reopened.items).toHaveLength(2);
    expect(await facts(page)).toEqual(corrected);
});

test('stale GPA and revoked load authority refuse standing confirmation while fresh reviewed standing preserves later facts', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, base, ids } = state;
    await loadReview(office); await loadProof(office);
    await interrupted(office, '**/load/record-confirm/', 'Confirm load determination', 'Back to determination editing');
    const load = (await json(office, base + '/load/determinations/', { term_id: ids.term })).items[0];
    await standingReview(office, load.id); await grade(state, 'B', 1); const graded = await facts(page);
    await office.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('This review is no longer current');
    await expect(office.getByRole('button', { name: 'Confirm changes', exact: true })).toBeDisabled();
    expect(await facts(page)).toEqual(graded);
    await office.getByRole('button', { name: 'Keep editing', exact: true }).click();
    await expect(office.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional independently reviewed GPA and selected retained load.');
    await standingReview(office, load.id);
    await page.request.post('/fixture/standing-authority/');
    await office.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    await expect(office.locator('#record-drawer')).not.toContainText('Fictional Browser Student');
    expect(await office.locator('#drawer-body').innerText()).not.toContain('Fictional independently reviewed GPA'); expect(await facts(page)).toEqual(graded);
    await page.request.post('/fixture/standing-authority/?restore=1');
    await standingReview(office, load.id);
    const accepted = await interrupted(office, '**/standing/commit/', 'Confirm changes', 'Keep editing');
    const after = await facts(page); expect(preserved(after)).toEqual(preserved(graded));
    const history = await json(office, base + '/standing/history/', {});
    expect(history.items[0].proposal).toMatchObject({ gpa_milli: 3000, load: { record_id: load.id } });
    const owner = await json(page, `/portal/api/students/${ids.student}/programs/${state.pursuit}/standing/`, {}, {});
    expect(JSON.stringify(owner)).not.toMatch(/Fictional independently reviewed GPA|record_id|quality_points|policy_reference/);
    await json(office, base + '/standing/commit/', accepted); expect(await facts(page)).toEqual(after);
    expect((await post(office, base + '/standing/commit/', accepted, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await post(page, `/portal/api/students/${ids.student}/programs/${state.pursuit}/standing/`, {}, { 'X-Fictional-Outsider': '1' })).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('a load review across institutional midnight requires a fresh date and retains the registrar draft', async ({ page }) => {
    const { office, ids, base } = await setup(page, { withGrade: false });
    expect((await page.request.post('/fixture/advance/?phase=load_before_midnight')).status()).toBe(200);
    await loadReview(office);
    await loadProof(office);
    const confirm = office.getByRole('button', { name: 'Confirm load determination', exact: true });
    const comparison = office.getByRole('region', { name: 'Confirm enrollment load determination', exact: true });
    await expect(comparison).toContainText('2027-08-20');
    const before = await facts(page);
    expect((await page.request.post('/fixture/advance/?phase=load_after_midnight')).status()).toBe(200);
    const refused = office.waitForResponse('**/load/record-confirm/');
    await confirm.click();
    expect((await refused).status()).toBe(409);
    expect(await facts(page)).toEqual(before);
    expect((await json(office, base + '/load/determinations/', { term_id: ids.term })).items).toEqual([]);

    await office.getByRole('button', { name: 'Back to determination editing', exact: true }).click();
    await expect(office.getByLabel('Reason for recording load', { exact: true }))
        .toHaveValue('Fictional dated load evidence for a separate standing decision.');
    await office.getByRole('button', { name: 'Review load determination', exact: true }).click();
    await expect(comparison).toContainText('2027-08-21');
    await confirm.click();
    await expect(confirm).toHaveCount(0);
    const saved = await json(office, base + '/load/determinations/', { term_id: ids.term });
    expect(saved.items).toHaveLength(1);
    expect(saved.items[0]).toMatchObject({ as_of_date: '2027-08-21', credits_milli: 3000 });
    expect(preserved(await facts(page))).toEqual(preserved(before));
});

test('saved load determinations recover without repeating confirmation and reopen on the exact term', async ({ page }) => {
    const { office, ids, base, registered } = await setup(page);
    await loadReview(office); await loadProof(office);
    const reference = (await office.getByText(/^Load determination reference: /).textContent()).split(' ').at(-1);
    const receipt = base + `/load/terms/${ids.term}/receipts/${reference}/`;
    await json(office, receipt, undefined, staff, 404);
    let confirmations = 0;
    await office.route('**/load/record-confirm/', async route => {
        confirmations++;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.abort('failed');
    });
    await office.getByRole('button', { name: 'Confirm load determination', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retry).toBeEnabled();
    const retained = await json(office, base + '/load/determinations/', { term_id: ids.term });
    expect(retained.items).toHaveLength(1);
    const accepted = await json(office, receipt);
    expect(accepted.item).toEqual(retained.items[0]);
    await json(page, receipt, undefined, {}, 403);
    await office.route('**/load/terms/*/receipts/**', route => route.fulfill({ status: 404, json: {} }), { times: 1 });
    const check = office.getByRole('button', { name: 'Check saved load determination', exact: true });
    await check.click();
    await expect(office.locator('#drawer-body')).toContainText('The saved determination could not be verified');
    await expect(retry).toBeEnabled();
    await check.click();
    await expect(office.getByRole('heading', { name: 'Original load determination · 27/FA', exact: true })).toBeFocused();
    expect(confirmations).toBe(1);
    await office.close();

    const fresh = await page.context().newPage();
    fresh.on('request', req => { if (req.url().endsWith('/load/record-confirm/')) confirmations++; });
    await loadReview(fresh);
    const credits = `/sis/students/${ids.student}/sections/${ids.section}/enrollments/${registered.enrollment_id}/registered-credits/`;
    const current = await json(fresh, credits + 'view/', {});
    const revised = await json(fresh, credits + 'review/', { expected_version: current.expected_version,
        expected_position: current.expected_position, registered_milli: 1500,
        reason: 'Fictional separate correction after the load determination.', acknowledged: true });
    await json(fresh, credits + 'confirm/', Object.fromEntries(['operation_id', 'expected_version', 'expected_position',
        'previous_registered_milli', 'registered_milli', 'reason', 'acknowledged', 'review_token'].map(key => [key, revised[key]])));
    await loadReview(fresh);
    await expect(fresh.locator('#drawer-body')).toContainText('1.5 registered credits');
    await fresh.getByRole('button', { name: 'Recorded determinations for this term', exact: true }).click();
    const finder = fresh.getByRole('button', { name: 'Find saved load determination', exact: true });
    await finder.press('Enter');
    const field = fresh.getByLabel('Load determination reference', { exact: true });
    await expect(field).toBeFocused();
    await field.fill(reference.toLowerCase());
    await fresh.route('**/load/terms/*/receipts/**', route => route.fulfill({ status: 409, json: {} }), { times: 1 });
    const freshCheck = fresh.getByRole('button', { name: 'Check saved load determination', exact: true });
    await freshCheck.press('Enter');
    await expect(fresh.locator('#drawer-body')).toContainText('Check the same reference again');
    await expect(field).toHaveValue(reference);
    await freshCheck.press('Enter');
    const drawer = fresh.locator('#drawer-body');
    await expect(drawer).toContainText(reference);
    await expect(drawer).toContainText('3 credits · Fictional full time');
    await expect(drawer).not.toContainText('Fictional dated load evidence');
    await fresh.getByRole('button', { name: 'Return to recorded determinations', exact: true }).press('Enter');
    await expect(finder).toBeFocused();
    expect(confirmations).toBe(1);
    expect(await json(fresh, base + '/load/determinations/', { term_id: ids.term })).toEqual(retained);
});

test('original credit receipt survives a later zero-credit correction and failed current read without changing retained load or awards', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids, base, registered } = state;
    await loadReview(office); await loadProof(office);
    await interrupted(office, '**/load/record-confirm/', 'Confirm load determination', 'Back to determination editing');
    const retained = await json(office, base + '/load/determinations/', { term_id: ids.term });
    const creditBase = `/sis/students/${ids.student}/sections/${ids.section}/enrollments/${registered.enrollment_id}/registered-credits/`;
    await correctionReview(office, ids.course_code);
    let original, accepted, attempts = 0;
    await office.route('**/registered-credits/confirm/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++attempts === 1) {
            original = command; const response = await route.fetch(); expect(response.status()).toBe(200); accepted = await response.json();
            return route.abort('failed');
        }
        expect(command).toEqual(original); await route.continue();
    });
    await office.getByRole('button', { name: 'Confirm registered-credit correction', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    const evidence = await json(office, creditBase + 'view/', {});
    const later = await json(office, creditBase + 'review/', { expected_version: evidence.expected_version, expected_position: evidence.expected_position,
        registered_milli: 0, reason: 'Fictional later separately verified zero-credit registration.', acknowledged: true });
    await json(office, creditBase + 'confirm/', Object.fromEntries(['operation_id', 'expected_version', 'expected_position', 'previous_registered_milli', 'registered_milli', 'reason', 'acknowledged', 'review_token'].map(key => [key, later[key]])));
    const afterLater = await facts(page); expect(preserved(afterLater)).toEqual(preserved(state.registered));
    const check = office.getByRole('button', { name: 'Check saved registered-credit correction', exact: true });
    const receiptPath = creditBase + 'receipts/' + original.operation_id + '/';
    await json(page, receiptPath, undefined, {}, 403);
    await office.route('**/registered-credits/receipts/**', route => route.fulfill({ status: 404, json: {} }), { times: 1 });
    await check.click();
    await expect(office.locator('#drawer-body')).toContainText('The saved result could not be verified');
    await expect(retry).toBeEnabled();
    await check.click(); await expect(office.locator('#drawer-body')).toContainText('This result confirms the original correction.');
    expect(attempts).toBe(1); expect(await facts(page)).toEqual(afterLater);
    expect(await json(office, creditBase + 'confirm/', original)).toEqual(accepted); expect(await facts(page)).toEqual(afterLater);
    expect(await json(office, base + '/load/determinations/', { term_id: ids.term })).toEqual(retained);
    let reads = 0;
    await office.route('**/registered-credits/view/', route => ++reads === 1
        ? route.fulfill({ status: 503, json: { error: 'Fictional current evidence outage.' } }) : route.continue());
    await office.getByRole('button', { name: 'Review current registered credits', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Retry registered-credit read', exact: true })).toBeEnabled();
    expect(await facts(page)).toEqual(afterLater);
    await office.getByRole('button', { name: 'Retry registered-credit read', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Original registered credits: 3. Current accepted registered credits: 0.');
    await expect(office.locator('#drawer-body')).toContainText('Awarded attempted credits: 3; completed credits: 3.');
    await office.getByRole('button', { name: 'Registered-credit history', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('3 → 1.5 registered credits');
    await expect(office.locator('#drawer-body')).toContainText('1.5 → 0 registered credits');
    expect(await office.locator('#drawer-body').innerText()).not.toContain('Fictional later separately');
    await office.getByRole('button', { name: 'Back to enrollment load', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('0 registered credits');
    const ownerBase = `/portal/api/students/${ids.student}/programs/${state.pursuit}/load/`;
    const owner = await json(page, ownerBase + 'review/', { term_id: ids.term }, {});
    expect(owner.credits_milli).toBe(0);
    const ownerRetained = await json(page, ownerBase + 'determinations/', { term_id: ids.term }, {});
    expect(ownerRetained.items[0].credits_milli).toBe(3000);
    expect(JSON.stringify(ownerRetained)).not.toMatch(/enrollment_id|review_token|Fictional dated load evidence/);
    expect(await json(office, base + '/standing/propose/', { load_id: retained.items[0].id })).toMatchObject({ gpa_milli: 4000, gpa_credits_milli: 3000 });
    expect(await facts(page)).toEqual(afterLater);
});

test('revoking the independent correction duty clears an uncertain accepted correction without losing its original receipt', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids, registered } = state;
    const creditBase = `/sis/students/${ids.student}/sections/${ids.section}/enrollments/${registered.enrollment_id}/registered-credits/`;
    await correctionReview(office, ids.course_code);
    let original, accepted;
    await office.route('**/registered-credits/confirm/', async route => {
        original = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        const response = await route.fetch(); expect(response.status()).toBe(200); accepted = await response.json(); await route.abort('failed');
    });
    await office.getByRole('button', { name: 'Confirm registered-credit correction', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    const afterAccepted = await facts(page);
    expect((await page.request.post('/fixture/registered-credit-authority/')).status()).toBe(200);
    await office.unroute('**/registered-credits/confirm/');
    await office.getByRole('button', { name: 'Check saved registered-credit correction', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    expect(await office.locator('#drawer-body').innerText()).not.toMatch(/Fictional verified|registered credits:|→/);
    await expect(office.locator('#drawer-title')).toHaveText('Registration record unavailable');
    await expect(office.locator('#drawer-body .record-task-navigation')).toHaveCount(0);
    expect(await facts(page)).toEqual(afterAccepted);
    await json(office, creditBase + 'history/', {}, staff, 403);
    expect((await page.request.post('/fixture/registered-credit-authority/?restore=1')).status()).toBe(200);
    expect(await json(office, creditBase + 'confirm/', original)).toEqual(accepted);
    expect(await facts(page)).toEqual(afterAccepted);
    expect((await post(office, creditBase + 'confirm/', original, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await post(page, creditBase + 'view/', {}, {})).status()).toBe(403);
    expect(await facts(page)).toEqual(afterAccepted);
    await loadReview(office); await office.getByRole('button', { name: `Registered credits · ${ids.course_code}`, exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Current accepted registered credits: 1.5.');
    await office.getByRole('button', { name: 'Registered-credit history', exact: true }).click();
    await expect(office.locator('#drawer-body article')).toHaveCount(1);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('registered-credit receipt recovery reopens the original correction in a new tab without submitting', async ({ page }) => {
    const state = await setup(page), { office, ids, registered } = state;
    const base = `/sis/students/${ids.student}/sections/${ids.section}/enrollments/${registered.enrollment_id}/registered-credits/`;
    await correctionReview(office, ids.course_code);
    const reference = (await office.getByText(/^Registered-credit correction reference: /).textContent()).split(' ').at(-1);
    const path = base + 'receipts/' + reference + '/';
    await json(office, path, undefined, staff, 404);
    let receipt;
    await office.route('**/registered-credits/confirm/', async route => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        receipt = await response.json();
        return route.abort('failed');
    });
    await office.getByRole('button', { name: 'Confirm registered-credit correction', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    expect(receipt.operation_id).toBe(reference);
    await office.close();
    const before = await facts(page);
    const fresh = await page.context().newPage();
    let posts = 0;
    fresh.on('request', request => { if (request.url().endsWith('/registered-credits/confirm/')) posts++; });
    await loadReview(fresh);
    await fresh.getByRole('button', { name: `Registered credits · ${ids.course_code}`, exact: true }).click();
    const finder = fresh.getByRole('button', { name: 'Find saved registered-credit correction', exact: true });
    await finder.press('Enter');
    const field = fresh.getByLabel('Registered-credit correction reference', { exact: true });
    const check = fresh.getByRole('button', { name: 'Check saved registered-credit correction', exact: true });
    await expect(field).toBeFocused();
    await field.fill(reference.toLowerCase());
    await fresh.route('**/registered-credits/receipts/**', route => route.fulfill({ status: 409, json: {} }), { times: 1 });
    await check.press('Enter');
    const drawer = fresh.locator('#drawer-body');
    await expect(drawer).toContainText('Check the same reference again');
    await expect(field).toHaveValue(reference);
    await check.press('Enter');
    await expect(drawer).toContainText('Original registered-credit correction verified.');
    await expect(drawer).toContainText(reference);
    await expect(drawer).not.toContainText('Fictional verified');
    expect(await json(fresh, path, undefined)).toEqual(receipt);
    await fresh.getByRole('button', { name: 'Review current registered credits', exact: true }).press('Enter');
    await expect(finder).toBeFocused();
    expect(posts).toBe(0);
    expect(await facts(page)).toEqual(before);
});

test('removed registered-credit receipt stays with the dropped attempt after a separate billed registration', async ({ page }) => {
    const { office, ids, registered } = await setup(page, { withGrade: false });
    await correctionReview(office, ids.course_code);
    const saved = office.waitForResponse(response => response.url().endsWith('/registered-credits/confirm/'));
    await office.getByRole('button', { name: 'Confirm registered-credit correction', exact: true }).click();
    const response = await saved;
    expect(response.status()).toBe(200);
    const original = await response.json();
    const drop = await json(office, `/sis/students/${ids.student}/sections/${ids.section}/drop-review/`, {
        enrollment_id: registered.enrollment_id,
    });
    await json(office, '/sis/registrations/drop/', { ...drop, student_id: ids.student, section_id: ids.section });
    const removed = await facts(page);
    expect(removed).toMatchObject({ enrollment_id: null, balance_minor: 0 });
    await page.goto('/portal/student/registration/');
    await register(page);
    const replacement = await facts(page);
    expect(replacement.enrollment_id).not.toBe(registered.enrollment_id);
    expect(replacement.credit_id).not.toBe(registered.credit_id);
    expect(replacement.balance_minor).toBe(10000);

    const archive = `/sis/students/${ids.student}/sections/${ids.section}/enrollments/${registered.enrollment_id}/registered-credits/`;
    const receipt = archive + 'receipts/' + original.operation_id + '/';
    await json(office, archive + 'view/', {}, staff, 404);
    await json(office, receipt.replace(registered.enrollment_id, replacement.enrollment_id), undefined, staff, 404);
    await json(page, receipt, undefined, {}, 403);

    const fresh = await page.context().newPage();
    let writes = 0;
    fresh.on('request', request => { if (request.url().endsWith('/registered-credits/confirm/')) writes++; });
    await officeView(fresh, 'Registration history');
    const lookup = fresh.getByRole('button', { name: 'Find a saved correction for removed registered credits', exact: true });
    await lookup.press('Enter');
    const field = fresh.getByLabel('Registered-credit correction reference', { exact: true });
    await expect(field).toBeFocused();
    await fresh.setViewportSize({ width: 320, height: 812 });
    const scan = await new AxeBuilder({ page: fresh }).include('#drawer-body')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => item.id)).toEqual([]);
    expect(await fresh.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await field.fill(original.operation_id);
    await fresh.route('**/registered-credits/receipts/**', route => route.fulfill({ status: 409, json: {} }), { times: 1 });
    const check = fresh.getByRole('button', { name: 'Check saved registered-credit correction', exact: true });
    await check.press('Enter');
    await expect(fresh.locator('#drawer-body')).toContainText('Check the same reference again.');
    await check.press('Enter');
    const drawer = fresh.locator('#drawer-body');
    await expect(drawer).toContainText('Original registered-credit correction verified.');
    await expect(drawer).toContainText(registered.enrollment_id);
    await expect(drawer).not.toContainText(replacement.enrollment_id);
    await expect(fresh.getByRole('button', { name: 'Review current registered credits', exact: true })).toHaveCount(0);
    await expect(fresh.getByRole('button', { name: 'Registered-credit history', exact: true })).toHaveCount(0);
    expect(await json(fresh, receipt, undefined)).toEqual(original);
    await fresh.getByRole('button', { name: 'Back to removed attempt history', exact: true }).press('Enter');
    await expect(lookup).toBeFocused();
    expect(writes).toBe(0);
    expect(await facts(page)).toEqual(replacement);
});

test('owner load terms and retained history recover independently after genuine registered-credit and determination changes', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids, base } = state;
    await loadReview(office); await loadProof(office);
    await interrupted(office, '**/load/record-confirm/', 'Confirm load determination', 'Back to determination editing');
    const original = (await json(office, base + '/load/determinations/', { term_id: ids.term })).items[0];
    await correctionReview(office, ids.course_code);
    await office.getByRole('button', { name: 'Confirm registered-credit correction', exact: true }).click();
    await office.getByRole('button', { name: 'Refresh enrollment load', exact: true }).click();
    await loadProof(office); await office.getByRole('button', { name: 'Confirm load determination', exact: true }).click();
    await expect(office.getByRole('heading', { name: 'Recorded enrollment load · 27/FA', exact: true })).toBeVisible();
    const beforeReads = await facts(page), ownerBase = `/portal/api/students/${ids.student}/programs/${state.pursuit}/load/`;
    await page.goto('/portal/student/progress/'); await page.getByRole('button', { name: /^Review progress ·/ }).click();
    const requests = [], pattern = '**/portal/api/students/*/programs/*/load/terms/';
    await page.route(pattern, route => {
        requests.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        return requests.length === 1 ? route.fulfill({ status: 503, json: { error: 'Fictional temporary term outage.' } }) : route.continue();
    });
    await page.getByRole('button', { name: 'Review enrollment load', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry enrollment-load terms', exact: true })).toBeEnabled();
    await expect(page.getByRole('button', { name: 'Back to program pursuits', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Retry enrollment-load terms', exact: true }).press('Enter');
    await page.getByRole('button', { name: /^27\/FA ·/ }).click();
    const root = page.getByRole('region', { name: 'Enrollment load', exact: true });
    await expect(root).toContainText('1.5 registered credits · Fictional part time');
    await root.getByText('How your enrollment load is classified', { exact: true }).press('Enter');
    await expect(root).toContainText('The next band, Fictional full time, starts at 3 credits.');
    await expect(root).toContainText('Your current total is 1.5 credits below that threshold.');
    let histories = 0;
    await page.route('**/portal/api/students/*/programs/*/load/determinations/', route => ++histories === 1
        ? route.fulfill({ status: 503, json: { error: 'Fictional retained-history outage.' } }) : route.continue());
    await page.getByRole('button', { name: 'Recorded determinations for this term', exact: true }).click();
    await page.getByRole('button', { name: 'Retry recorded determinations', exact: true }).click();
    await expect(root).toContainText('3 credits · Fictional full time'); await expect(root).toContainText('1.5 credits · Fictional part time');
    expect(await root.innerText()).not.toMatch(/Fictional dated load evidence|Fictional verified registered quantity/);
    const exact = ownerBase + `terms/${ids.term}/determinations/${original.id}/`;
    const selected = await json(page, exact, undefined, {});
    expect(selected).toMatchObject({ status: 'recorded', operation_id: original.id, term_id: ids.term,
        item: { credits_milli: 3000 } });
    expect(selected.item).not.toHaveProperty('id');
    expect(selected.item.term).not.toHaveProperty('id');
    expect(selected.item.policy).not.toHaveProperty('version_id');
    expect(selected.item).not.toHaveProperty('items');
    await json(page, exact.replace('/terms/' + ids.term, '/terms/' + ids.program), undefined, {}, 404);
    await json(page, exact, undefined, { 'X-Fictional-Outsider': '1' }, 403);
    await json(page, exact.replace('/api/students/', '/api/advising/students/'), undefined, {}, 403);
    const finder = root.getByRole('button', { name: 'Find saved load determination', exact: true });
    await finder.press('Enter');
    const reference = root.getByLabel('Load determination reference', { exact: true });
    await reference.fill(original.id.toLowerCase());
    await page.route('**' + exact, route => route.fulfill({ status: 503, json: { error: 'Fictional temporary lookup outage.' } }),
        { times: 1 });
    const lookup = root.getByRole('button', { name: 'Check saved load determination', exact: true });
    await lookup.press('Enter');
    await expect(root.getByRole('alert')).toContainText('Check the same reference again.');
    await expect(reference).toHaveValue(original.id);
    await lookup.press('Enter');
    await expect(root.getByRole('heading', { name: 'Original load determination · 27/FA' })).toBeFocused();
    await expect(root).toContainText('3 credits · Fictional full time');
    await expect(root).not.toContainText('1.5 credits · Fictional part time');
    const currentReview = ownerBase + 'review/';
    await page.route('**' + currentReview, route => route.fulfill({
        status: 503, json: { error: 'Fictional temporary working review outage.' },
    }), { times: 1 });
    const compare = root.getByRole('button', { name: 'Compare with current registration', exact: true });
    await compare.press('Enter');
    await expect(root.getByRole('alert')).toContainText('Try the comparison again.');
    await expect(root).toContainText('3 credits · Fictional full time');
    const comparisonRead = page.waitForResponse('**' + currentReview);
    await compare.press('Enter');
    const current = await comparisonRead;
    expect(current.status()).toBe(200);
    expect(current.headers()['cache-control']).toContain('no-store');
    expect(await current.json()).toMatchObject({ student_id: ids.student, pursuit_id: state.pursuit, credits_milli: 1500 });
    await expect(root.getByText('Compare with the working review', { exact: true })).toBeFocused();
    await expect(root).toContainText('Credits: 3 · Fictional full time');
    await expect(root).toContainText('Credits: 1.5 · Fictional part time');
    await expect(root).toContainText('The working review shows 1.5 fewer credits.');
    await root.getByRole('button', { name: 'Return to recorded determinations', exact: true }).press('Enter');
    await expect(finder).toBeFocused();
    await page.getByRole('button', { name: 'Back to current load review', exact: true }).click();
    await expect(root).toContainText('1.5 registered credits');
    expect(requests).toHaveLength(2); expect(requests[1]).toEqual(requests[0]); expect(histories).toBe(3);
    const retained = await json(page, ownerBase + 'determinations/', { term_id: ids.term }, {});
    expect(retained.items).toHaveLength(2); expect(retained.items.every(item => item.id === undefined)).toBe(true);
    expect((await json(office, base + '/load/determinations/', { term_id: ids.term })).items.find(item => item.id === original.id)).toEqual(original);
    expect((await post(page, ownerBase + 'review/', { term_id: ids.term }, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await post(page, ownerBase + 'determinations/', { term_id: ids.term }, { 'X-Fictional-Outsider': '1' })).status()).toBe(403);
    await root.getByRole('button', { name: 'Recorded determinations for this term', exact: true }).click();
    await finder.press('Enter');
    await reference.fill(original.id);
    await page.route('**' + exact, route => route.fulfill({ json: {
        ...selected, item: { ...selected.item, classification: { label: 'Fictional part time' } },
    } }));
    await lookup.press('Enter');
    await expect(page.getByRole('alert')).toContainText('Current program access is unavailable');
    await expect(root).toHaveCount(0);
    await expect(lookup).toHaveCount(0);
    expect(await facts(page)).toEqual(beforeReads);
});

const policyBase = '/sis/enrollment-load/policy/';
const policyBands = minimum => ({ bands: [
    { code: 'PART', label: 'Fictional part time', min_credits_milli: 0 },
    { code: 'FULL', label: 'Fictional full time', min_credits_milli: minimum },
] });
async function policyOffice(office, program = null) {
    await office.goto('/admin/workspace/students/');
    await office.getByRole('button', { name: 'Configure enrollment load policies', exact: true }).click();
    if (program) {
        await office.getByRole('button', { name: 'Program policies', exact: true }).click();
        await office.getByLabel('Find a program', { exact: true }).fill(program.program_code); await office.getByLabel('Find a program', { exact: true }).press('Enter');
        await office.getByRole('button', { name: `${program.program_code} · ${program.program_title}`, exact: true }).click();
    }
}
async function changePolicy(office, minimum, reason) {
    await office.getByRole('group', { name: 'Band 2', exact: true }).getByLabel('Minimum credits', { exact: true }).fill(minimum);
    await office.getByLabel('Reason for change', { exact: true }).fill(reason);
    await office.getByRole('button', { name: 'Review policy', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Publish policy', exact: true })).toBeEnabled();
}
async function publishPolicy(office, program, definition, reason) {
    const view = await json(office, policyBase + 'view/', { program_id: program });
    const reviewed = await json(office, policyBase + 'review/', { program_id: program, definition, revision: view.revision, reason });
    const command = Object.fromEntries(['program_id', 'operation_id', 'definition', 'revision', 'reason', 'review_token'].map(key => [key, reviewed[key]]));
    return json(office, policyBase + 'publish/', command);
}

test('institution policy recovery preserves a later publication and distinct earlier load determinations after a lost accepted reply', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids, base } = state;
    await loadReview(office); await loadProof(office); await office.getByRole('button', { name: 'Confirm load determination', exact: true }).click();
    await expect(office.getByRole('heading', { name: 'Recorded enrollment load · 27/FA', exact: true })).toBeVisible();
    const retained = (await json(office, base + '/load/determinations/', { term_id: ids.term })).items[0], before = await facts(page);
    await policyOffice(office); await changePolicy(office, '4', 'Fictional first separately reviewed institutional bands.');
    let original, accepted, attempts = 0;
    await office.route('**/enrollment-load/policy/publish/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++attempts === 1) {
            original = command; const response = await route.fetch(); expect(response.status()).toBe(200); accepted = await response.json(); return route.abort('failed');
        }
        expect(command).toEqual(original); await route.continue();
    });
    await office.getByRole('button', { name: 'Publish policy', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    const interim = await json(office, base + '/load/record-review/', { term_id: ids.term, reason: 'Fictional observation under the first new policy.', policy_selection: null });
    await json(office, base + '/load/record-confirm/', { term_id: ids.term, operation_id: interim.operation_id, revision: interim.revision,
        reason: interim.reason, review_token: interim.review_token, policy_selection: null });
    const later = await publishPolicy(office, null, policyBands(2000), 'Fictional later independently approved institutional policy.');
    const afterLater = await facts(page); expect(preserved(afterLater)).toEqual(preserved(before));
    await office.getByRole('button', { name: 'Check saved load policy publication', exact: true }).press('Enter');
    await expect(office.locator('#drawer-body')).toContainText(`Publication ${accepted.version} confirms the original instruction.`);
    expect(attempts).toBe(1); expect(await json(office, policyBase + 'publish/', original)).toEqual(accepted); expect(await facts(page)).toEqual(afterLater);
    await office.getByRole('button', { name: 'Review current policy', exact: true }).click();
    await expect(office.getByRole('group', { name: 'Band 2', exact: true }).getByLabel('Minimum credits', { exact: true })).toHaveValue('2');
    expect((await json(office, policyBase + 'view/', { program_id: null })).state.position).toBe(later.version);
    const records = await json(office, base + '/load/determinations/', { term_id: ids.term });
    expect(records.items.find(item => item.id === retained.id)).toEqual(retained);
    expect(records.items[0]).toMatchObject({ credits_milli: 3000, classification: { code: 'PART' }, policy: { publication_version: accepted.version } });
    const owner = await json(page, `/portal/api/students/${ids.student}/programs/${state.pursuit}/load/review/`, { term_id: ids.term }, {});
    expect(owner).toMatchObject({ credits_milli: 3000, classification: { code: 'FULL' } });
    expect(JSON.stringify(owner)).not.toMatch(/Fictional first separately|Fictional later independently|review_token/);
    expect(await json(office, base + '/standing/propose/', { load_id: retained.id })).toMatchObject({ gpa_milli: 4000, gpa_credits_milli: 3000 });
    expect(await facts(page)).toEqual(afterLater);
    await office.close();
    const reopened = await page.context().newPage();
    await reopened.setExtraHTTPHeaders(staff);
    await policyOffice(reopened);
    await reopened.getByLabel('Reason for change', { exact: true }).fill('Fictional unsent policy draft.');
    await reopened.getByRole('button', { name: 'Find a saved load policy publication', exact: true }).click();
    const reference = reopened.getByLabel('Publication reference', { exact: true });
    await expect(reference).toBeFocused();
    await reference.fill(accepted.operation_id);
    let lookups = 0;
    await reopened.route('**/enrollment-load/policy/receipt/', async route => {
        const body = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        expect(body).toEqual({ program_id: null, operation_id: accepted.operation_id });
        if (++lookups === 1) return route.fulfill({ status: 503, json: { error: 'Fictional interrupted read.' } });
        await route.continue();
    });
    await reference.press('Enter');
    await expect(reopened.getByRole('alert')).toContainText('Load-policy evidence could not be loaded');
    const savedResponse = reopened.waitForResponse('**/enrollment-load/policy/receipt/');
    await reopened.getByRole('button', { name: 'Retry load-policy read', exact: true }).press('Enter');
    const captured = await savedResponse;
    expect(captured.headers()['cache-control']).toContain('no-store');
    expect(captured.headers()['phpdebugbar-id']).toBeUndefined();
    const saved = await captured.json();
    expect(saved).toMatchObject({
        program_id: null, operation_id: accepted.operation_id, version: accepted.version,
        definition: policyBands(4000), current: { position: later.version, definition: policyBands(2000) },
    });
    expect(saved).not.toHaveProperty('reason');
    await expect(reopened.getByRole('heading', { name: 'Saved load policy publication', exact: true })).toBeFocused();
    await expect(reopened.getByRole('heading', { name: 'Original publication ' + accepted.version, exact: true })).toBeVisible();
    await expect(reopened.getByRole('heading', { name: 'Current publication ' + later.version, exact: true })).toBeVisible();
    const accessibility = await new AxeBuilder({ page: reopened }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);
    expect(lookups).toBe(2);
    await reopened.getByRole('button', { name: 'Back to editing', exact: true }).click();
    await expect(reopened.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional unsent policy draft.');
    await json(reopened, policyBase + 'receipt/', { program_id: null, operation_id: accepted.operation_id }, {}, 403);
    expect(await facts(page)).toEqual(afterLater);
});

test('program policy recovery requires a fresh fallback comparison and preserves accepted inheritance after independent duty revocation', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids, base } = state, before = await facts(page);
    const program = (await json(office, `/sis/students/${ids.student}/programs/`, {})).items.find(item => item.id === state.pursuit);
    await policyOffice(office, program); await office.getByLabel('Use separate program bands', { exact: true }).check();
    await changePolicy(office, '5', 'Fictional separately evidenced program override.');
    await publishPolicy(office, null, policyBands(6000), 'Fictional institution fallback changes before program confirmation.');
    const changed = await facts(page);
    await office.getByRole('button', { name: 'Publish policy', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Publish policy', exact: true })).toBeDisabled(); expect(await facts(page)).toEqual(changed);
    await office.getByRole('button', { name: 'Reload policy evidence', exact: true }).click();
    await expect(office.getByRole('group', { name: 'Band 2', exact: true }).getByLabel('Minimum credits', { exact: true })).toHaveValue('5');
    await expect(office.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional separately evidenced program override.');
    await office.getByRole('button', { name: 'Review policy', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Fictional full time: 6 or more credits');
    await office.getByRole('button', { name: 'Publish policy', exact: true }).click();
    await office.getByRole('button', { name: 'Review current policy', exact: true }).click();
    await office.getByLabel('Use separate program bands', { exact: true }).uncheck();
    await office.getByLabel('Reason for change', { exact: true }).fill('Fictional accepted return to institutional inheritance.');
    await office.getByRole('button', { name: 'Review policy', exact: true }).click();
    let original, accepted;
    await office.route('**/enrollment-load/policy/publish/', async route => {
        original = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        const response = await route.fetch(); expect(response.status()).toBe(200); accepted = await response.json(); await route.abort('failed');
    });
    await office.getByRole('button', { name: 'Publish policy', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    const inherited = await facts(page); expect(preserved(inherited)).toEqual(preserved(before));
    expect((await page.request.post('/fixture/load-policy-authority/')).status()).toBe(200);
    await office.unroute('**/enrollment-load/policy/publish/'); await retry.click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    expect(await office.locator('#drawer-body').innerText()).not.toContain('Fictional accepted return'); expect(await facts(page)).toEqual(inherited);
    expect((await page.request.post('/fixture/load-policy-authority/?restore=1')).status()).toBe(200);
    expect(await json(office, policyBase + 'publish/', original)).toEqual(accepted); expect(await facts(page)).toEqual(inherited);
    const current = await json(office, policyBase + 'view/', { program_id: program.program_id });
    expect(current.state.definition).toBeNull(); expect(current.effective).toMatchObject({ source: 'global', definition: policyBands(6000) });
    expect((await post(office, policyBase + 'publish/', original, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await post(page, policyBase + 'view/', { program_id: null })).status()).toBe(403);
    expect(await facts(page)).toEqual(inherited);
});

test('policy history recovery suppresses a retired accepted page after the actual independent history duty is revoked', async ({ page }) => {
    test.setTimeout(150000);
    const { office } = await setup(page); await policyOffice(office);
    await office.getByLabel('Reason for change', { exact: true }).fill('Fictional private unfinished policy rationale.');
    let release, started; const held = new Promise(resolve => { release = resolve; }), pending = new Promise(resolve => { started = resolve; });
    const pattern = '**/enrollment-load/policy/history/'; let reads = 0;
    await office.route(pattern, async route => {
        if (++reads > 1) return route.continue();
        const response = await route.fetch(); expect(response.status()).toBe(200); started(); await held; await route.fulfill({ response });
    });
    await office.getByRole('button', { name: 'Publication history', exact: true }).click(); await pending;
    await office.getByRole('button', { name: 'Back to editing', exact: true }).click();
    await expect(office.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional private unfinished policy rationale.');
    expect((await page.request.post('/fixture/load-policy-authority/?history=1')).status()).toBe(200); const revoked = await facts(page);
    await office.getByRole('button', { name: 'Publication history', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    const response = office.waitForResponse(r => r.url().endsWith('/policy/history/')); release(); await (await response).finished(); await office.unroute(pattern);
    await office.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    expect(await office.locator('#drawer-body').innerText()).not.toMatch(/Fictional private unfinished|Fictional published registration-load/);
    expect(await facts(page)).toEqual(revoked);
    expect((await page.request.post('/fixture/load-policy-authority/?history=1&restore=1')).status()).toBe(200);
    await policyOffice(office); await office.getByRole('button', { name: 'Publication history', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Fictional published registration-load bands.');
    expect(await facts(page)).toEqual(revoked);
});

const standingPolicyBase = '/sis/academic-standing/proposal-policy/';
async function standingPolicyOffice(office) {
    await office.goto('/admin/workspace/students/');
    await office.getByRole('button', { name: 'Configure academic standing definitions', exact: true }).click();
    await office.getByRole('button', { name: 'Standing proposal policy', exact: true }).click();
    await expect(office.getByLabel('Reason for policy publication', { exact: true })).toBeVisible();
}
async function publishStandingPolicy(office, rules, reason) {
    const current = await json(office, standingPolicyBase, {});
    const review = await json(office, standingPolicyBase + 'review/', { rules, version: current.version, reason });
    const command = Object.fromEntries(['publication_id', 'rules', 'version', 'reason', 'review_token'].map(key => [key, review[key]]));
    return json(office, standingPolicyBase + 'publish/', command);
}
async function recordedLoad(state) {
    await loadReview(state.office); await loadProof(state.office);
    await state.office.getByRole('button', { name: 'Confirm load determination', exact: true }).click();
    await expect(state.office.getByRole('heading', { name: 'Recorded enrollment load · 27/FA', exact: true })).toBeVisible();
    return (await json(state.office, state.base + '/load/determinations/', { term_id: state.ids.term })).items[0];
}

test('standing policy original recovery preserves a later publication and the original accepted student standing evidence', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids, base } = state, load = await recordedLoad(state);
    await standingReview(office, load.id); await office.getByRole('button', { name: 'Confirm changes', exact: true }).click(); await notice(page);
    const retained = await json(office, base + '/standing/history/', {}), before = await facts(page);
    await standingPolicyOffice(office);
    await office.getByLabel('GPA floor', { exact: true }).nth(1).fill('4.500');
    await office.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional first reviewed standing threshold.');
    await office.getByRole('button', { name: 'Review proposal policy', exact: true }).click();
    let original, accepted, attempts = 0;
    await office.route('**/proposal-policy/publish/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++attempts === 1) {
            original = command; const response = await route.fetch(); expect(response.status()).toBe(200); accepted = await response.json(); return route.abort('failed');
        }
        expect(command).toEqual(original); await route.continue();
    });
    await office.getByRole('button', { name: 'Publish proposal policy', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    const rules = (await json(office, standingPolicyBase, {})).rules; rules.bands[1].minimum_gpa_milli = 3800;
    const later = await publishStandingPolicy(office, rules, 'Fictional later independently approved standing threshold.');
    const afterLater = await facts(page); expect(preserved(afterLater)).toEqual(preserved(before));
    await office.getByRole('button', { name: 'Check saved standing policy publication', exact: true }).press('Enter');
    await expect(office.locator('#drawer-body')).toContainText(`Publication ${accepted.version} confirms the original instruction.`);
    expect(attempts).toBe(1); expect(await json(office, standingPolicyBase + 'publish/', original)).toEqual(accepted); expect(await facts(page)).toEqual(afterLater);
    await office.getByRole('button', { name: 'Review current standing policy', exact: true }).click();
    await expect(office.getByLabel('GPA floor', { exact: true }).nth(1)).toHaveValue('3.800');
    expect((await json(office, standingPolicyBase, {})).version).toBe(later.version);
    expect(await json(office, base + '/standing/history/', {})).toEqual(retained);
    const future = await json(office, base + '/standing/propose/', { load_id: load.id });
    expect(future).toMatchObject({ gpa_milli: 4000, gpa_credits_milli: 3000, policy_version: later.version, standing: { title: 'Fictional good standing' } });
    const owner = await json(page, `/portal/api/students/${ids.student}/programs/${state.pursuit}/standing/`, {}, {});
    expect(owner.items[0].title).toBe('Fictional good standing'); expect(JSON.stringify(owner)).not.toMatch(/policy_publication_id|Fictional first reviewed|Fictional later independently|review_token/);
    expect(await facts(page)).toEqual(afterLater);
    await office.close();
    const reopened = await page.context().newPage();
    await reopened.setExtraHTTPHeaders(staff);
    await standingPolicyOffice(reopened);
    await reopened.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional unsent standing draft.');
    await reopened.getByRole('button', { name: 'Find a saved standing policy publication', exact: true }).click();
    const reference = reopened.getByLabel('Standing policy publication reference', { exact: true });
    await expect(reference).toBeFocused();
    await reference.fill(accepted.publication_id);
    const response = reopened.waitForResponse('**/proposal-policy/receipt/');
    await reference.press('Enter');
    const savedResponse = await response;
    expect(savedResponse.headers()['cache-control']).toContain('no-store');
    expect(savedResponse.headers()['phpdebugbar-id']).toBeUndefined();
    const saved = await savedResponse.json();
    expect(saved).toMatchObject({
        publication_id: accepted.publication_id, version: accepted.version, rules: original.rules,
        current: { publication_id: later.publication_id, version: later.version, rules },
    });
    expect(saved).not.toHaveProperty('reason');
    await expect(reopened.getByRole('heading', { name: 'Saved standing policy publication', exact: true })).toBeFocused();
    await expect(reopened.getByRole('heading', { name: 'Original publication ' + accepted.version, exact: true })).toBeVisible();
    await expect(reopened.getByRole('heading', { name: 'Current publication ' + later.version, exact: true })).toBeVisible();
    await json(reopened, standingPolicyBase + 'receipt/', { publication_id: accepted.publication_id }, {}, 403);
    expect(await facts(page)).toEqual(afterLater);
});

test('standing policy authority loss clears an uncertain accepted publication while restored authority recovers its original receipt', async ({ page }) => {
    test.setTimeout(150000);
    const state = await setup(page), { office, ids } = state, before = await facts(page);
    await standingPolicyOffice(office);
    await office.getByLabel('GPA floor', { exact: true }).nth(1).fill('4.200');
    await office.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional private standing policy duty recovery.');
    await office.getByRole('button', { name: 'Review proposal policy', exact: true }).click();
    let original, accepted;
    await office.route('**/proposal-policy/publish/', async route => {
        original = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        const response = await route.fetch(); expect(response.status()).toBe(200); accepted = await response.json(); await route.abort('failed');
    });
    await office.getByRole('button', { name: 'Publish proposal policy', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    const published = await facts(page); expect(preserved(published)).toEqual(preserved(before));
    expect((await page.request.post('/fixture/standing-policy-authority/')).status()).toBe(200);
    await office.unroute('**/proposal-policy/publish/'); await retry.click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    expect(await office.locator('#drawer-body').innerText()).not.toContain('Fictional private standing policy'); expect(await facts(page)).toEqual(published);
    expect((await page.request.post('/fixture/standing-policy-authority/?restore=1')).status()).toBe(200);
    expect(await json(office, standingPolicyBase + 'publish/', original)).toEqual(accepted); expect(await facts(page)).toEqual(published);
    expect((await post(office, standingPolicyBase + 'publish/', original, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await post(page, standingPolicyBase, {})).status()).toBe(403);
    const owner = await json(page, `/portal/api/students/${ids.student}/programs/${state.pursuit}/standing/`, {}, {});
    expect(owner.items).toEqual([]); expect(await facts(page)).toEqual(published);
});

test('standing policy program override publishes genuine choices and later disabling preserves accepted program-scoped student standing', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids, base } = state, load = await recordedLoad(state), before = await facts(page);
    const program = (await json(office, `/sis/students/${ids.student}/programs/`, {})).items.find(item => item.id === state.pursuit);
    await standingPolicyOffice(office);
    await office.getByRole('button', { name: 'Add program policy', exact: true }).click();
    await office.getByLabel('Find a program or academic level', { exact: true }).fill(program.program_code);
    await office.getByRole('button', { name: 'Search policy targets', exact: true }).click();
    await office.getByRole('heading', { name: `${program.program_code} · ${program.program_title}`, exact: true }).locator('..')
        .getByRole('button', { name: 'Use this policy target', exact: true }).click();
    await office.getByLabel('GPA floor', { exact: true }).nth(1).fill('4.500');
    await office.getByRole('button', { name: 'Back to proposal policy', exact: true }).first().click();
    await office.getByLabel('Reason for policy publication', { exact: true }).fill('Fictional reviewed program-specific standing threshold.');
    await office.getByRole('button', { name: 'Review proposal policy', exact: true }).click();
    let original;
    await office.route('**/proposal-policy/publish/', route => {
        original = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')); return route.continue();
    });
    await office.getByRole('button', { name: 'Publish proposal policy', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Review current standing policy', exact: true })).toBeVisible();
    await standingReview(office, load.id); await office.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    const history = await json(office, base + '/standing/history/', {});
    expect(history.items[0].proposal).toMatchObject({ scope: { kind: 'program', code: program.program_code, title: program.program_title }, policy_version: 2 });
    const rules = (await json(office, standingPolicyBase, {})).rules; rules.overrides[0].rules.enabled = false;
    await publishStandingPolicy(office, rules, 'Fictional later explicit program proposal disablement.');
    const disabled = await facts(page); expect(preserved(disabled)).toEqual(preserved(before));
    expect(await json(office, standingPolicyBase + 'publish/', original)).toMatchObject({ version: 2, publication_id: original.publication_id });
    expect(await json(office, base + '/standing/history/', {})).toEqual(history);
    await json(office, base + '/standing/propose/', { load_id: load.id }, staff, 422);
    const owner = await json(page, `/portal/api/students/${ids.student}/programs/${state.pursuit}/standing/`, {}, {});
    expect(owner.items[0].title).toBe('Fictional academic review');
    expect(JSON.stringify(owner)).not.toMatch(/Fictional reviewed program-specific|policy_publication_id|review_token/); expect(await facts(page)).toEqual(disabled);
});

test('standing evidence recovery retains the selected term and earlier load across genuine credit and GPA corrections', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids, base } = state, originalLoad = await recordedLoad(state);
    await correctionReview(office, ids.course_code);
    await office.getByRole('button', { name: 'Confirm registered-credit correction', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Refresh enrollment load', exact: true })).toBeVisible();
    const laterLoad = await recordedLoad(state); expect(laterLoad.credits_milli).toBe(1500);
    const rules = (await json(office, standingPolicyBase, {})).rules; rules.gpa_basis = 'term';
    await publishStandingPolicy(office, rules, 'Fictional selected posting-term standing assessment.');
    await officeView(office, 'Academic standing');
    let termAttempts = 0, originalTermQuery;
    await office.route('**/standing/proposal-terms/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++termAttempts === 1) { originalTermQuery = command; return route.fulfill({ status: 503, json: { error: 'Fictional interrupted term read.' } }); }
        expect(command).toEqual(originalTermQuery); await route.continue();
    });
    await office.getByRole('button', { name: 'Choose proposal term', exact: true }).click();
    await office.getByRole('button', { name: 'Retry standing evidence read', exact: true }).click();
    await office.locator('#drawer-body section').filter({ hasText: '27/FA' })
        .getByRole('button', { name: 'Use this posting term', exact: true }).click();
    await office.unroute('**/standing/proposal-terms/'); expect(termAttempts).toBe(2);
    await office.getByRole('button', { name: 'Choose recorded load determination', exact: true }).click();
    await office.locator('#drawer-body section').filter({ hasText: '27/FA' })
        .getByRole('button', { name: 'Use this posting term', exact: true }).click();
    await office.locator('#drawer-body section').filter({ hasText: originalLoad.id })
        .getByRole('button', { name: 'Use this determination', exact: true }).click();
    let calculations = 0, firstCalculation;
    await office.route('**/standing/propose/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++calculations === 1) { firstCalculation = command; const response = await route.fetch(); expect(response.status()).toBe(200); return route.abort('failed'); }
        expect(command).toEqual(firstCalculation); await route.continue();
    });
    await office.getByRole('button', { name: 'Propose from current GPA', exact: true }).click();
    await office.getByRole('button', { name: 'Retry standing calculation', exact: true }).click();
    await expect(office.getByLabel('Effective from', { exact: true })).toBeVisible(); await office.unroute('**/standing/propose/');
    await office.getByLabel('Effective from', { exact: true }).fill('2027-08-21');
    await office.getByLabel('Policy reference (optional)', { exact: true }).fill('Fictional retained selected-term handbook.');
    await office.getByLabel('Reason for change', { exact: true }).fill('Fictional selected original load and recalculated term GPA.');
    const grading = await json(office, `/sis/sections/${ids.section}/students/${ids.student}/grade-choices/`, { enrollment_id: state.registered.enrollment_id });
    await grade(state, 'B', grading.current_version); const corrected = await facts(page);
    await office.getByRole('button', { name: 'Review changes', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Standing evidence changed or is incomplete');
    expect(await facts(page)).toEqual(corrected);
    await office.getByRole('button', { name: 'Propose from current GPA', exact: true }).click();
    await expect(office.getByLabel('Effective from', { exact: true })).toHaveValue('2027-08-21');
    await expect(office.getByLabel('Policy reference (optional)', { exact: true })).toHaveValue('Fictional retained selected-term handbook.');
    await expect(office.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional selected original load and recalculated term GPA.');
    await office.getByRole('button', { name: 'Review changes', exact: true }).click();
    const accepted = await interrupted(office, '**/standing/commit/', 'Confirm changes', 'Keep editing');
    const history = await json(office, base + '/standing/history/', {});
    expect(history.items[0].proposal).toMatchObject({ gpa_milli: 3000, gpa_credits_milli: 3000, assessment: { basis: 'term', term_code: '27/FA' },
        load: { record_id: originalLoad.id, credits_milli: 3000, classification: { code: 'FULL' } } });
    const loads = await json(office, base + '/load/determinations/', { term_id: ids.term });
    expect(loads.items.find(item => item.id === originalLoad.id)).toEqual(originalLoad);
    expect(loads.items.find(item => item.id === laterLoad.id)).toEqual(laterLoad);
    const after = await facts(page); expect(preserved(after)).toEqual(preserved(corrected));
    await json(office, base + '/standing/commit/', accepted); expect(await facts(page)).toEqual(after);
    const owner = await json(page, `/portal/api/students/${ids.student}/programs/${state.pursuit}/standing/`, {}, {});
    expect(JSON.stringify(owner)).not.toMatch(/record_id|handbook|recalculated|review_token/);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('standing original confirmation recovery preserves a genuine later correction through a failed required current read', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, base } = state, load = await recordedLoad(state);
    await standingReview(office, load.id);
    let original, receipt, attempts = 0;
    await office.route('**/standing/commit/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++attempts === 1) { original = command; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json(); return route.abort('failed'); }
        expect(command).toEqual(original); await route.continue();
    });
    await office.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    const current = await json(office, base + '/standing/');
    const later = await json(office, base + '/standing/review/', { rows: current.rows.map(row => ({ ...row, starts_on: '2027-08-22' })),
        revision: current.revision, reason: 'Fictional later verified effective-date correction.', historical_evidence: false, proposal: null });
    const laterCommand = Object.fromEntries(['rows', 'revision', 'reason', 'operation_id', 'review_token', 'historical_evidence', 'proposal'].map(key => [key, later[key] ?? null]));
    await json(office, base + '/standing/commit/', laterCommand); const afterLater = await facts(page);
    let reads = 0;
    await office.route(`**${base}/standing/`, async route => {
        if (++reads === 1) return route.fulfill({ status: 503, json: { error: 'Fictional interrupted current evidence.' } });
        await route.continue();
    });
    await retry.click(); await expect(retry).toBeEnabled();
    await expect(office.getByRole('button', { name: 'Keep editing', exact: true })).toBeDisabled();
    await office.getByRole('button', { name: 'Close record', exact: true }).click(); await expect(retry).toBeVisible();
    await retry.press('Enter'); await expect(office.getByLabel('Effective from', { exact: true })).toHaveValue('2027-08-22');
    expect(attempts).toBe(3); expect(await facts(page)).toEqual(afterLater);
    expect(await json(office, base + '/standing/commit/', original)).toEqual(receipt); expect(await facts(page)).toEqual(afterLater);
    const history = await json(office, base + '/standing/history/', {});
    expect(history.items).toHaveLength(2);
    expect(history.items.find(item => item.reason === 'Fictional later verified effective-date correction.').rows[0].starts_on).toBe('2027-08-22');
    expect(history.items.find(item => item.proposal)?.proposal.load.record_id).toBe(load.id);
    expect((await post(office, base + '/standing/commit/', original, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
});

test('standing receipts reopen without resubmission and separate the accepted dates from later periods', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, base } = state, load = await recordedLoad(state);
    await standingReview(office, load.id);
    const drawer = office.locator('#drawer-body');
    let original, commands = 0;
    const commitPath = '**/standing/commit/';
    await office.route(commitPath, async route => {
        commands++;
        original = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        const accepted = await route.fetch();
        expect(accepted.status()).toBe(200);
        return route.abort('failed');
    });
    await drawer.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    const check = drawer.getByRole('button', { name: 'Check saved standing decision', exact: true });
    await expect(check).toBeEnabled();
    await office.unroute(commitPath);
    const current = await json(office, base + '/standing/');
    const later = await json(office, base + '/standing/review/', {
        rows: current.rows.map(row => ({ ...row, starts_on: '2027-08-22' })), revision: current.revision,
        reason: 'Fictional later verified effective-date correction.', historical_evidence: false, proposal: null,
    });
    await notice(page, true);
    await expect(page.getByText('Standing decision reference: ' + original.operation_id, { exact: true })).toBeVisible();
    await json(office, base + '/standing/commit/', later);
    const afterLater = await facts(page);
    await office.route(commitPath, async route => { commands++; return route.continue(); });
    const receiptPath = base + '/standing/receipts/' + original.operation_id + '/';
    await office.route('**' + receiptPath, route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    await check.press('Enter');
    await expect(drawer.getByRole('alert')).toContainText('Could not read a saved standing decision');
    await expect(drawer.getByRole('button', { name: 'Keep editing', exact: true })).toBeDisabled();
    await check.press('Enter');
    await expect(drawer.getByRole('heading', { name: 'Saved standing decision', exact: true })).toBeFocused();
    await expect(drawer).toContainText(original.rows[0].starts_on);
    await expect(drawer).not.toContainText('2027-08-22');
    await expect(drawer).not.toContainText(original.reason);
    await expect(drawer).toContainText(load.id);
    const savedDecision = await json(office, receiptPath);
    expect(savedDecision.proposal).toMatchObject({ gpa_milli: 4000, load: { record_id: load.id, credits_milli: 3000 } });
    const timeline = await json(office, base + '/standing/history/', { cursor: null });
    expect(savedDecision.recorded_at).toBe(timeline.items.find(item => item.version === savedDecision.version).recorded_at);
    await expect(drawer.getByText(/^Decision recorded /)).toBeVisible();
    const comparison = drawer.getByRole('region', { name: 'Current standing periods', exact: true });
    await office.route('**' + base + '/standing/', route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    await drawer.getByRole('button', { name: 'Compare with current academic standing', exact: true }).press('Enter');
    await expect(comparison.getByRole('alert')).toContainText('Try the comparison again.');
    await expect(drawer).toContainText(original.rows[0].starts_on);
    const read = office.waitForResponse(response => response.url().endsWith(base + '/standing/') && response.request().method() === 'GET');
    await drawer.getByRole('button', { name: 'Compare with current academic standing', exact: true }).press('Enter');
    const comparisonResponse = await read;
    expect(comparisonResponse.status()).toBe(200);
    expect(comparisonResponse.headers()['cache-control']).toContain('no-store');
    await expect(comparison.getByRole('heading')).toBeFocused();
    await expect(comparison).toContainText('2027-08-22');
    await expect(drawer).toContainText(original.rows[0].starts_on);
    await office.setViewportSize({ width: 320, height: 900 });
    expect(await drawer.evaluate(element => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
    const accessibility = await new AxeBuilder({ page: office }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);
    await office.setViewportSize({ width: 1280, height: 900 });
    expect(commands).toBe(1);
    await drawer.getByRole('button', { name: 'Read current academic standing', exact: true }).click();
    await expect(drawer.getByLabel('Effective from', { exact: true })).toHaveValue('2027-08-22');

    await officeView(office, 'Academic standing');
    await drawer.getByRole('button', { name: 'Find saved standing decision', exact: true }).click();
    const reference = drawer.getByRole('textbox', { name: 'Standing decision reference', exact: true });
    await reference.fill('00000000000000000000000001'); await reference.press('Enter');
    await expect(drawer.getByRole('alert')).toContainText('Could not read a saved standing decision');
    await reference.fill(original.operation_id); await reference.press('Enter');
    await expect(drawer.getByRole('heading', { name: 'Saved standing decision', exact: true })).toBeFocused();
    await expect(drawer).toContainText(original.rows[0].starts_on);
    expect((await page.request.post('/fixture/standing-authority/')).status()).toBe(200);
    const restricted = await json(office, receiptPath);
    expect(restricted.proposal).toMatchObject({ gpa_milli: 4000, load: { restricted: true } });
    expect(JSON.stringify(restricted)).not.toContain(load.id);
    await drawer.getByRole('button', { name: 'Find saved standing decision', exact: true }).click();
    await reference.press('Enter');
    await expect(drawer.getByRole('heading', { name: 'Saved standing decision', exact: true })).toBeFocused();
    await expect(drawer).toContainText('Enrollment-load duty is required to view the retained load details.');
    await expect(drawer).not.toContainText(load.id);
    await office.route('**' + receiptPath, route => route.fulfill({
        json: { ...restricted, proposal: { ...restricted.proposal, policy_version: -1 } },
    }), { times: 1 });
    await drawer.getByRole('button', { name: 'Find saved standing decision', exact: true }).click();
    await reference.press('Enter');
    await expect(drawer.getByRole('alert')).toBeVisible();
    await expect(drawer.getByRole('heading', { name: 'Saved standing decision', exact: true })).toHaveCount(0);
    await expect(drawer).not.toContainText(load.id);
    await json(page, receiptPath, undefined, {}, 403);
    await page.request.post('/fixture/standing-authority/?standing=1');
    await json(office, receiptPath, undefined, staff, 403);
    const ownerPath = `/portal/api/students/${state.ids.student}/programs/${state.pursuit}/standing/decisions/${original.operation_id}/`;
    const savedOwner = await json(page, ownerPath, undefined, {});
    expect(savedOwner).toMatchObject({ operation_id: original.operation_id, recorded_at: savedDecision.recorded_at,
        items: [{ starts_on: original.rows[0].starts_on }] });
    expect(Object.keys(savedOwner.items[0]).sort()).toEqual(['code', 'ends_on', 'starts_on', 'title']);
    expect(JSON.stringify(savedOwner)).not.toContain(load.id);
    await json(page, ownerPath, undefined, { 'X-Fictional-Outsider': '1' }, 403);
    const absent = ownerPath.replace(original.operation_id, '00000000000000000000000001');
    await json(page, absent, undefined, {}, 404);

    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await page.getByRole('link', { name: 'Open this pursuit’s standing', exact: true }).press('Enter');
    const content = page.locator('#campus-service-content');
    const find = content.getByRole('button', { name: 'Find a saved standing decision', exact: true });
    await expect(content).toContainText('2027-08-22');
    await find.press('Enter');
    await page.route('**' + ownerPath, route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    const ownerReference = content.getByLabel('Standing decision reference', { exact: true });
    await ownerReference.fill(original.operation_id.toLowerCase());
    await ownerReference.press('Enter');
    await expect(content.getByRole('alert')).toContainText('Check the same reference again.');
    await expect(ownerReference).toHaveValue(original.operation_id);
    await ownerReference.press('Enter');
    await expect(content.getByRole('heading', { name: 'Original academic standing decision', exact: true })).toBeFocused();
    const result = content.getByRole('region', { name: 'Original academic standing decision', exact: true });
    await expect(result.getByText(/^Decision recorded /)).toBeVisible();
    await expect(result).toContainText(original.rows[0].starts_on);
    await expect(result).not.toContainText('2027-08-22');
    await expect(result).not.toContainText(original.reason);
    await content.getByRole('button', { name: 'Return to current academic standing', exact: true }).press('Enter');
    await expect(content).toContainText('2027-08-22');
    expect(await facts(page)).toEqual(afterLater);
    expect(commands).toBe(1);
});

test('retired standing load evidence cannot restore private drafts after the actual independent load duty is revoked', async ({ page }) => {
    test.setTimeout(150000);
    const state = await setup(page), { office, ids, base } = state, load = await recordedLoad(state);
    await officeView(office, 'Academic standing');
    await office.getByLabel('Reason for change', { exact: true }).fill('Fictional private selected standing rationale.');
    let release, arrived; const gate = new Promise(resolve => { release = resolve; }), accepted = new Promise(resolve => { arrived = resolve; });
    let reads = 0;
    await office.route('**/load/determinations/', async route => {
        if (++reads === 1) { const response = await route.fetch(); expect(response.status()).toBe(200); arrived(); await gate; return route.fulfill({ response }); }
        await route.continue();
    });
    await office.getByRole('button', { name: 'Choose recorded load determination', exact: true }).click();
    await office.locator('#drawer-body section').filter({ hasText: '27/FA' }).getByRole('button', { name: 'Use this posting term', exact: true }).click();
    await accepted; await office.getByRole('button', { name: 'Back to academic standing', exact: true }).click();
    await page.request.post('/fixture/standing-authority/');
    const before = await facts(page);
    await office.getByRole('button', { name: 'Choose recorded load determination', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    release(); await expect(office.getByLabel('Reason for change', { exact: true })).toHaveCount(0);
    await expect(office.locator('#drawer-body')).not.toContainText('Fictional private selected standing rationale.');
    await expect(office.getByRole('button', { name: 'Use this determination', exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/standing-authority/?restore=1');
    await office.getByRole('button', { name: 'Reopen academic standing', exact: true }).click();
    await expect(office.getByLabel('Reason for change', { exact: true })).toHaveValue('');
    expect((await json(office, base + '/load/determinations/', { term_id: ids.term })).items[0]).toEqual(load);
    expect(await facts(page)).toEqual(before);
});

async function definitionOffice(office, code = null) {
    await office.goto('/admin/workspace/students/');
    await office.getByRole('button', { name: 'Configure academic standing definitions', exact: true }).click();
    if (code) await office.locator('#drawer-body section').filter({ hasText: code }).getByRole('button', { name: 'Edit definition', exact: true }).click();
}
async function saveDefinition(office, row, changes = {}) {
    const operation = await json(office, '/sis/ui/operation-id/');
    return json(office, '/sis/academic-standing/save/', { id: row.id, version: row.version, code: row.code,
        title: row.title, active: row.active, ...changes, operation_id: operation.id });
}

test('definition creation original recovery preserves later retirement and an accepted student label without changing academic facts', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids, base } = state, academic = await facts(page);
    await definitionOffice(office); await office.getByRole('button', { name: 'Add definition', exact: true }).click();
    await office.getByLabel('Code', { exact: true }).fill('FICT.NEW');
    await office.getByLabel('Name', { exact: true }).fill('Fictional original new standing');
    let original, receipt, attempts = 0;
    await office.route('**/academic-standing/save/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++attempts === 1) { original = command; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json(); return route.abort('failed'); }
        expect(command).toEqual(original); await route.continue();
    });
    await office.getByRole('button', { name: 'Save definition', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    const definition = receipt.definition, period = await json(office, '/sis/ui/operation-id/');
    const current = await json(office, base + '/standing/');
    const review = await json(office, base + '/standing/review/', { rows: [{ id: period.id, definition_id: definition.id, code: definition.code,
        title: definition.title, starts_on: '2027-08-20', ends_on: null, policy_reference: 'Fictional original handbook.' }], revision: current.revision,
        reason: 'Fictional separately accepted student determination.', historical_evidence: false, proposal: null });
    await json(office, base + '/standing/commit/', Object.fromEntries(['rows', 'revision', 'reason', 'operation_id', 'review_token', 'historical_evidence', 'proposal'].map(key => [key, review[key] ?? null])));
    const acceptedHistory = await json(office, base + '/standing/history/', {});
    const later = await saveDefinition(office, definition, { title: 'Fictional later renamed library label' });
    const retired = await saveDefinition(office, later.definition, { active: false }); const afterLater = await facts(page);
    await retry.press('Enter'); await expect(office.locator('#drawer-body')).toContainText('Fictional original new standing');
    expect(attempts).toBe(2); expect(await facts(page)).toEqual(afterLater);
    await office.unroute('**/academic-standing/save/');
    let reads = 0;
    await office.route(`**/academic-standing/definitions/${definition.id}/`, async route => {
        if (++reads === 1) return route.fulfill({ status: 503, json: { error: 'Fictional interrupted definition read.' } });
        await route.continue();
    });
    await office.getByRole('button', { name: 'Read current standing definition', exact: true }).click();
    await office.getByRole('button', { name: 'Retry standing definition read', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Fictional later renamed library label');
    await expect(office.locator('#drawer-body')).toContainText('Retired');
    expect(await json(office, '/sis/academic-standing/save/', original)).toEqual(receipt);
    expect(await json(office, `/sis/academic-standing/definitions/${definition.id}/`, {})).toEqual(retired.definition);
    expect(await json(office, base + '/standing/history/', {})).toEqual(acceptedHistory);
    const owner = await json(page, `/portal/api/students/${ids.student}/programs/${state.pursuit}/standing/`, {}, {});
    expect(owner.items[0].title).toBe('Fictional original new standing'); expect(JSON.stringify(owner)).not.toMatch(/handbook|separately accepted|review_token/);
    expect(preserved(await facts(page))).toEqual(preserved(academic)); expect(await facts(page)).toEqual(afterLater);
    await json(page, `/sis/academic-standing/definitions/${definition.id}/`, {}, {}, 403);
    expect((await post(office, '/sis/academic-standing/save/', original, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
});

test('definition stale comparison retains the raw draft and accepted save survives actual configuration-duty loss', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, base } = state, load = await recordedLoad(state);
    await standingReview(office, load.id); await office.getByRole('button', { name: 'Confirm changes', exact: true }).click(); await notice(page);
    const standing = await json(office, base + '/standing/history/', {});
    const definition = (await json(office, '/sis/academic-standing/definitions/', { search: 'FICT-GOOD' })).items[0];
    await definitionOffice(office, 'FICT-GOOD');
    await office.getByLabel('Name', { exact: true }).fill('  Fictional private retained label draft  ');
    const intervening = await saveDefinition(office, definition, { title: 'Fictional intervening library title' });
    await office.getByRole('button', { name: 'Save definition', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Save definition', exact: true })).toBeDisabled();
    await office.getByRole('button', { name: 'Compare current definition', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Fictional intervening library title');
    await office.getByRole('button', { name: 'Keep my draft with this current version', exact: true }).click();
    await expect(office.getByLabel('Name', { exact: true })).toHaveValue('  Fictional private retained label draft  ');
    let original, receipt;
    await office.route('**/academic-standing/save/', async route => {
        original = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json(); await route.abort('failed');
    });
    await office.getByRole('button', { name: 'Save definition', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled(); await office.unroute('**/academic-standing/save/');
    expect(receipt.definition.version).toBe(intervening.definition.version + 1); const accepted = await facts(page);
    await page.request.post('/fixture/standing-policy-authority/'); await retry.click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    await expect(office.getByLabel('Name', { exact: true })).toHaveCount(0); expect(await facts(page)).toEqual(accepted);
    await page.request.post('/fixture/standing-policy-authority/?restore=1');
    expect(await json(office, '/sis/academic-standing/save/', original)).toEqual(receipt); expect(await facts(page)).toEqual(accepted);
    expect(await json(office, base + '/standing/history/', {})).toEqual(standing);
    await notice(page); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('retired manual standing choices cannot restore a private draft after actual standing-management duty loss', async ({ page }) => {
    test.setTimeout(150000);
    const state = await setup(page), { office, base } = state, load = await recordedLoad(state);
    await standingReview(office, load.id); await office.getByRole('button', { name: 'Confirm changes', exact: true }).click(); await notice(page);
    const originalHistory = await json(office, base + '/standing/history/', {});
    await officeView(office, 'Academic standing'); await office.getByLabel('Reason for change', { exact: true }).fill('Fictional private manual selection draft.');
    let release, arrived; const gate = new Promise(resolve => { release = resolve; }), accepted = new Promise(resolve => { arrived = resolve; }); let reads = 0;
    await office.route('**/academic-standing/choices/', async route => {
        if (++reads === 1) { const response = await route.fetch(); expect(response.status()).toBe(200); arrived(); await gate; return route.fulfill({ response }); }
        await route.continue();
    });
    await office.getByRole('button', { name: 'Add period', exact: true }).click(); await accepted;
    await office.getByRole('button', { name: 'Back', exact: true }).click();
    await expect(office.getByLabel('Reason for change', { exact: true })).toHaveValue('Fictional private manual selection draft.');
    await page.request.post('/fixture/standing-authority/?standing=1'); const before = await facts(page);
    await office.getByRole('button', { name: 'Add period', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared'); release();
    await expect(office.getByRole('button', { name: 'Use standing', exact: true })).toHaveCount(0);
    await expect(office.getByLabel('Reason for change', { exact: true })).toHaveCount(0); expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/standing-authority/?standing=1&restore=1');
    await office.getByRole('button', { name: 'Reopen academic standing', exact: true }).click();
    await expect(office.getByLabel('Reason for change', { exact: true })).toHaveValue('');
    expect(await json(office, base + '/standing/history/', {})).toEqual(originalHistory); expect(await facts(page)).toEqual(before);
});
