const { test, expect } = require('@playwright/test');
const { start, facts, post } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const drawer = page => page.locator('#record-drawer');
const studio = page => page.locator('dialog.degree-audit-studio');
const academic = async (page, student) => (await (await page.request.get(`/sis/students/${student}/transcript/`,
    { headers: staff })).json()).credits;
test.use({ timezoneId: 'UTC' });

async function prepare(page) {
    const ids = await start(page, '?program_transition=1');
    await page.clock.setFixedTime(new Date('2026-08-10T17:00:00Z'));
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/workspace/students/');
    await page.locator('#directory-search').fill('Fictional');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    const before = await facts(page);
    expect(before).toMatchObject({ credits: 2, balance_minor: 20000, enrollment_id: null });
    return { ids, before, earlier: await academic(page, ids.student) };
}

async function change(page, ids, interrupted = false) {
    await drawer(page).getByRole('button', { name: 'Change program', exact: true }).click();
    await drawer(page).getByLabel('Academic program', { exact: false }).selectOption(ids.next_program);
    await drawer(page).getByLabel('Program entry term', { exact: false }).selectOption(ids.term);
    await drawer(page).getByLabel('Reason for this program change', { exact: false }).fill('Fictional reviewed program replacement.');
    await drawer(page).getByRole('button', { name: 'Review program change', exact: true }).click();
    let original, lost = false;
    const pattern = '**/sis/students/*/programs/change/commit/';
    await page.route(pattern, async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (!lost) {
            lost = true; original = command;
            if (interrupted) {
                const response = await route.fetch(); expect(response.status()).toBe(201);
                return route.abort('failed');
            }
        } else expect(JSON.stringify(command) === JSON.stringify(original)).toBe(true);
        await route.continue();
    });
    await drawer(page).getByRole('button', { name: 'Confirm program change', exact: true }).click();
    if (interrupted) {
        await expect(drawer(page).getByRole('button', { name: 'Revise program change', exact: true })).toBeDisabled();
        const accepted = await facts(page);
        await drawer(page).getByRole('button', { name: 'Retry original academic decision', exact: true }).click();
        await expect(drawer(page)).toContainText('This decision opened the new pursuit and closed the former pursuit.');
        expect(await facts(page)).toEqual(accepted);
    } else await expect(drawer(page)).toContainText('This decision opened the new pursuit and closed the former pursuit.');
    await page.unroute(pattern);
    const programs = await (await post(page, `/sis/students/${ids.student}/programs/`, {}, staff)).json();
    const next = programs.items.find(p => p.program_id === ids.next_program);
    expect(next).toMatchObject({ status: 'active', is_primary: true });
    expect(programs.items.find(p => p.id === ids.prior_pursuit).status).toBe('closed');
    const record = await (await page.request.get(`/sis/students/${ids.student}/record/`)).json();
    expect(record).toMatchObject({ id: ids.student, person_id: ids.person, active: true,
        primary_program: { id: ids.next_program }, entry_term: { id: ids.term } });
    return { next: next.id, original };
}

async function approve(page, ids, next, interrupted = false) {
    await drawer(page).getByRole('button', { name: 'Review earlier coursework', exact: true }).click();
    await expect(studio(page).getByRole('checkbox')).toHaveCount(2);
    for (const box of await studio(page).getByRole('checkbox').all()) await box.check();
    await studio(page).getByRole('button', { name: 'Review selected coursework', exact: true }).click();
    await studio(page).getByLabel('Reason and evidence for the selected coursework').fill('Fictional separate evidence for both earlier courses.');
    await studio(page).getByRole('button', { name: 'Review reuse approvals', exact: true }).click();
    let original, lost = false;
    const pattern = '**/sis/students/*/academic-work-pursuits/reuse/commit/';
    await page.route(pattern, async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (!lost) {
            lost = true; original = command;
            if (interrupted) {
                const response = await route.fetch(); expect(response.status()).toBe(200);
                return route.abort('failed');
            }
        } else expect(JSON.stringify(command) === JSON.stringify(original)).toBe(true);
        await route.continue();
    });
    await studio(page).getByRole('button', { name: 'Confirm selected reuse approvals', exact: true }).click();
    if (interrupted) {
        await expect(studio(page).getByRole('button', { name: 'Change work selection', exact: true })).toBeDisabled();
        const accepted = await facts(page);
        await studio(page).getByRole('button', { name: 'Retry original academic decision', exact: true }).click();
        await expect(studio(page)).toContainText('2 reuse approvals recorded.');
        expect(await facts(page)).toEqual(accepted);
    } else await expect(studio(page)).toContainText('2 reuse approvals recorded.');
    await page.unroute(pattern);
    const inventory = await (await post(page, `/sis/students/${ids.student}/academic-work-pursuits/`, { assignment_id: next }, staff)).json();
    expect(inventory.items.map(row => row.owner.id)).toEqual([ids.prior_pursuit, ids.prior_pursuit]);
    expect(inventory.items.every(row => row.reuse_assignment_ids.includes(next))).toBe(true);
    return original;
}

test('program replacement, grouped reuse and owner registration preserve earlier facts through lost replies', async ({ page }) => {
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    const { ids, before, earlier } = await prepare(page);
    const { next, original } = await change(page, ids, true);
    const changed = await facts(page);
    expect(changed.financial_digest).toBe(before.financial_digest);
    expect(changed).toMatchObject({ persons: before.persons, students: before.students, credits: 2 });
    expect(JSON.stringify(await academic(page, ids.student)) === JSON.stringify(earlier)).toBe(true);
    const request = { student_id: ids.student, section_id: ids.section, assignment_id: next };
    const blocked = await post(page, '/portal/api/registration/review/', request, { 'X-Fictional-Staff': '0' });
    expect(blocked.status()).toBe(200);
    expect((await blocked.json()).students[0].prerequisites.status).toBe('missing');
    expect(await facts(page)).toEqual(changed);
    await approve(page, ids, next, true);
    expect((await facts(page)).financial_digest).toBe(before.financial_digest);
    expect(JSON.stringify(await academic(page, ids.student)) === JSON.stringify(earlier)).toBe(true);
    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/registration/');
    const review = await post(page, '/portal/api/registration/review/', request);
    expect(review.status()).toBe(200);
    expect((await review.json()).students[0].prerequisites.status).toBe('met');
    const card = page.locator('.campus-course-card').filter({ hasText: ids.course_code });
    await card.getByRole('button', { name: 'Review & register', exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    expect(await facts(page)).toMatchObject({ credits: 3, balance_minor: 30000 });
    const retained = (await academic(page, ids.student)).filter(row => ids.prior_credits.includes(row.id));
    expect(JSON.stringify(retained) === JSON.stringify(earlier)).toBe(true);
    expect((await post(page, `/sis/students/${ids.student}/programs/change/commit/`, original)).status()).toBe(403);
    expect(errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('reuse revocation invalidates an owner review while accepted original approvals preserve later revocation', async ({ page }) => {
    const { ids, before } = await prepare(page);
    const { next } = await change(page, ids);
    const original = await approve(page, ids, next, true);
    expect((await facts(page)).financial_digest).toBe(before.financial_digest);
    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/registration/');
    const card = page.locator('.campus-course-card').filter({ hasText: ids.course_code });
    await card.getByRole('button', { name: 'Review & register', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm registration', exact: true })).toBeEnabled();
    const work = ids.prior_credits[0];
    const base = `/sis/students/${ids.student}/academic-work-pursuits/`;
    const revoke = await post(page, `${base}${work}/review/`, { action: 'revoke_reuse', assignment_id: next,
        reason: 'Fictional later evidence revokes earlier reuse.' }, staff);
    expect(revoke.status()).toBe(200);
    expect((await post(page, `${base}${work}/commit/`, { review_token: (await revoke.json()).review_token }, staff)).status()).toBe(200);
    const revoked = await facts(page);
    await page.getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeVisible();
    expect(await facts(page)).toEqual(revoked);
    expect((await post(page, `${base}reuse/commit/`, original, staff)).status()).toBe(200);
    expect(await facts(page)).toEqual(revoked);
    const data = await (await post(page, base, { assignment_id: next }, staff)).json();
    expect(data.items.find(row => row.id === work).reuse_assignment_ids).not.toContain(next);
    expect((await post(page, `${base}reuse/commit/`, original, { 'X-Fictional-Outsider': '1' })).status()).toBe(403);
    expect(await facts(page)).toEqual(revoked);
});

for (const changing of [true, false]) test(`verify a saved program ${changing ? 'replacement' : 'assignment'} without repeating the decision`, async ({ page }) => {
    test.setTimeout(180000);
    const { ids, before, earlier } = await prepare(page);
    const base = '/sis/students/' + ids.student + '/programs/';
    const control = name => drawer(page).getByRole('button', { name, exact: true });
    await control(changing ? 'Change program' : 'Assign an additional program').click();
    await drawer(page).getByLabel('Academic program', { exact: false }).selectOption(ids.next_program);
    await drawer(page).getByLabel('Program entry term', { exact: false }).selectOption(ids.term);
    await drawer(page).getByLabel(changing ? 'Reason for this program change' : 'Reason for this assignment', { exact: false })
        .fill('Fictional private registrar review.');
    await control(changing ? 'Review program change' : 'Review program assignment').click();
    const operation = await drawer(page).locator('code').last().textContent();
    const data = { operation_id: operation };
    const lookup = base + 'receipt/';
    expect(await (await post(page, lookup, data, staff)).json()).toEqual({ receipt: null });
    let writes = 0;
    await page.route('**' + base + '*/commit/', async route => {
        writes++;
        expect((await route.fetch()).status()).toBe(201);
        await route.abort('failed');
    });
    await control(changing ? 'Confirm program change' : 'Confirm program assignment').press('Enter');
    const check = control('Check saved assignment or change');
    await expect(check).toBeVisible();
    const after = await facts(page);
    await page.route('**' + lookup, route => route.abort('failed'), { times: 1 });
    await check.press('Enter');
    await expect(drawer(page).getByText(/program decision could not be confirmed/)).toBeFocused();
    const read = page.waitForResponse('**' + lookup);
    await check.press('Enter');
    const response = await read;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    const { receipt } = await response.json();
    expect(receipt).toMatchObject({ ...data, student_id: ids.student, program_id: ids.next_program, entry_term_id: ids.term,
        from_assignment_id: changing ? ids.prior_pursuit : null, action: changing ? 'change' : 'assign' });
    expect(receipt).not.toHaveProperty('reason');
    await expect(drawer(page)).toContainText('This is the original decision.');
    await page.goto('/admin/workspace/students/');
    await page.locator('#directory-search').fill('Fictional');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await drawer(page).locator('summary').filter({ hasText: 'Find assignment or change receipt' }).click();
    const input = drawer(page).getByLabel('Program assignment or change reference');
    await input.fill(operation.toLowerCase());
    await input.press('Enter');
    await expect(drawer(page)).toContainText(operation);
    await expect(drawer(page)).toContainText(receipt.program_title);
    await expect(drawer(page)).not.toContainText('Fictional private registrar review.');
    if (changing) {
        const current = page.waitForRequest(request => request.url().endsWith('/academic-work-pursuits/'));
        await control('Review earlier coursework').press('Enter');
        const body = new URLSearchParams((await current).postData());
        expect(JSON.parse(body.get('_workspace_json')).assignment_id).toBe(receipt.assignment_id);
        await expect(studio(page).getByRole('checkbox')).toHaveCount(2);
    }
    expect((await post(page, lookup, data, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(writes).toBe(1);
    expect(await facts(page)).toEqual(after);
    expect(after.financial_digest).toBe(before.financial_digest);
    expect(await academic(page, ids.student)).toEqual(earlier);
});

test('group and single coursework receipts recover without writes and show later revocation separately', async ({ page }) => {
    test.setTimeout(180000);
    const { ids, earlier, before } = await prepare(page);
    const { next } = await change(page, ids);
    const base = `/sis/students/${ids.student}/academic-work-pursuits/`;
    const control = name => studio(page).getByRole('button', { name, exact: true });
    let writes = 0;
    await page.route('**' + base + '*/commit/', async route => {
        writes++;
        const saved = await route.fetch();
        expect(saved.status()).toBe(200);
        await route.abort('failed');
    });
    async function recover(label) {
        const reference = await studio(page).getByText('Coursework decision reference', { exact: false })
            .locator('code').textContent();
        await control(label).click();
        const check = control('Check saved coursework decision');
        await expect(check).toBeVisible();
        await expect(check).toBeEnabled();
        const saved = await facts(page);
        const read = page.waitForResponse(response => response.url().endsWith('/receipt/'));
        await check.press('Enter');
        const response = await read;
        expect(response.status()).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        const { receipt } = await response.json();
        expect(receipt.operation_id).toBe(reference);
        expect(JSON.stringify(receipt)).not.toMatch(/reason|actor_id|review_token|work_hash/);
        await expect(check).toHaveCount(0);
        expect(await facts(page)).toEqual(saved);
        return receipt;
    }
    await drawer(page).getByRole('button', { name: 'Review earlier coursework', exact: true }).click();
    await expect(studio(page).getByRole('checkbox')).toHaveCount(2);
    for (const box of await studio(page).getByRole('checkbox').all()) await box.check();
    await control('Review selected coursework').click();
    await studio(page).getByLabel('Reason and evidence for the selected coursework').fill('Fictional approval of earlier coursework.');
    await control('Review reuse approvals').click();
    const group = await recover('Confirm selected reuse approvals');
    expect(group.items).toHaveLength(2);
    expect(group.items.every(row => row.applies_now)).toBe(true);
    await control('Revoke reuse for this pursuit').first().click();
    await studio(page).getByLabel('Reason and supporting evidence').fill('Fictional revocation of a single approval.');
    await control('Review decision').click();
    const revoke = await recover('Confirm reviewed decision');
    expect(revoke.items).toMatchObject([{ action: 'revoke_reuse', applies_now: false }]);
    const after = await facts(page);
    await page.goto('/admin/workspace/students/');
    await page.locator('#directory-search').fill('Fictional');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await require('./support/workspace-actions.cjs').recordAction(page, 'Degree requirements');
    await control('Work attribution & reuse').click();
    async function lookup(label, operation) {
        await studio(page).locator('summary').filter({ hasText: label }).press('Enter');
        await studio(page).getByLabel('Coursework decision reference', { exact: true }).fill(operation.toLowerCase());
        await control(label).press('Enter');
        await expect(studio(page)).toContainText(operation);
    }
    await lookup('Find a grouped reuse receipt', group.operation_id);
    await expect(studio(page)).toContainText('Current attribution includes this pursuit.');
    await expect(studio(page)).toContainText('Current attribution excludes this pursuit.');
    await control('Back to coursework').click();
    await control('Attribution & reuse history').first().click();
    await lookup('Find a coursework decision receipt', revoke.operation_id);
    await expect(studio(page)).toContainText('Reuse revoked');
    expect(writes).toBe(2);
    expect(after.financial_digest).toBe(before.financial_digest);
    expect(await academic(page, ids.student)).toEqual(earlier);
    expect(await facts(page)).toEqual(after);
    const input = { assignment_id: next, operation_id: group.operation_id };
    expect((await post(page, base + 'reuse/receipt/', input, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    const historyPath = base + revoke.items[0].credit_id + '/history/';
    const readHistory = () => post(page, historyPath, { cursor: null }, staff);
    const acceptedHistory = await readHistory();
    expect(acceptedHistory.status()).toBe(200);
    expect(acceptedHistory.headers()['cache-control']).toContain('no-store');
    const recorded = await acceptedHistory.json();
    expect(recorded.items.map(item => item.action)).toEqual(['attribute', 'approve_reuse', 'revoke_reuse']);
    const authority = '/fixture/coursework-attribution-authority/';
    expect((await page.request.post(authority)).ok()).toBe(true);
    expect((await readHistory()).status()).toBe(403);
    expect(await academic(page, ids.student)).toEqual(earlier);
    expect((await page.request.post(authority + '?restore=1')).ok()).toBe(true);
    const restored = await readHistory();
    expect(restored.status()).toBe(200);
    expect(await restored.json()).toEqual(recorded);
    expect(await facts(page)).toEqual(after);
    await page.setExtraHTTPHeaders({});
    expect((await post(page, base + 'reuse/receipt/', input)).status()).toBe(403);
});
