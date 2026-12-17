const { test, expect } = require('@playwright/test');
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { workspaceTool } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const work = page => page.getByRole('region', { name: 'Application checklist and follow-up', exact: true });
const guidance = page => page.getByRole('region', { name: 'Application next steps', exact: true });
const payload = req => JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json'));
async function json(page, path, data, headers = {}, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function officeView(office) {
    await office.goto('/admin/workspace/applications/'); await office.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await office.getByLabel('Search this workspace', { exact: true }).press('Enter'); await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await expect(office.getByLabel('Answer version', { exact: true })).toBeEnabled();
    await office.getByRole('button', { name: 'Checklist & follow-up', exact: true }).click();
}
async function setup(page, presets = false, readStudents = false) {
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    const ids = await start(page, '?applicant=1&admission_evidence=1'
        + (presets ? '&checklist_authoring=1' : '') + (readStudents ? '&admission_student_read=1' : ''));
    await page.goto('/portal/apply/'); await page.getByLabel('Choose your academic program').selectOption(ids.program);
    await page.getByLabel('When would you like to begin?').selectOption(ids.term); await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await page.getByRole('textbox', { name: 'Your study plans', exact: true }).fill('Fictional original plans retained through checklist handoff.');
    await page.getByRole('button', { name: 'Review answers', exact: true }).click(); await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('Submitted');
    const application = (await json(page, '/portal/api/applications/')).items[0].id, base = `/sis/applications/${application}/`;
    const office = await page.context().newPage(); office.on('pageerror', e => errors.push(e.message)); await office.setExtraHTTPHeaders(staff); await officeView(office);
    const colleagues = await json(office, '/sis/admissions/assignees/?search=Fictional', undefined, staff);
    expect(colleagues.items.length).toBeGreaterThan(0);
    expect(Object.keys(colleagues.items[0])).toEqual(['id', 'person_id', 'given_name', 'family_name', 'institutional_id']);
    await work(office).getByRole('button', { name: 'Add item', exact: true }).click();
    await work(office).getByLabel('Item', { exact: true }).fill('Fictional institution-reviewed requirement');
    await work(office).getByLabel('Instructions', { exact: true }).fill('Fictional public instructions for this application.');
    await work(office).getByLabel('Progress', { exact: true }).selectOption('received');
    await work(office).getByText('Routing & next steps', { exact: true }).click();
    await work(office).getByLabel('Office shown to applicant', { exact: true }).fill('Fictional admissions office');
    await work(office).getByLabel('Next step shown to applicant', { exact: true }).fill('Fictional owner handoff before admission.');
    await work(office).getByLabel('Private staff notes', { exact: true }).fill('Fictional restricted checklist review note.');
    await work(office).getByLabel('Assignment', { exact: true }).selectOption('me');
    return { ids, office, application, base, errors, baseline: await facts(page) };
}
async function recover(office, pattern, current, label) {
    let command, result, attempts = 0, failRead = false;
    await office.route(pattern, async route => {
        if (route.request().method() !== 'POST') return route.continue();
        const data = payload(route.request()); attempts++;
        if (attempts === 1) { command = data; const accepted = await route.fetch(); expect(accepted.status()).toBe(200); result = await accepted.json(); return route.abort('failed'); }
        expect(data).toEqual(command); if (attempts === 2) failRead = true; await route.continue();
    });
    const currentPattern = typeof current === 'string' ? current : '**/sis/admissions/checklists/*/';
    await office.route(currentPattern, route => {
        if (route.request().method() === 'GET' && failRead) return route.fulfill({ status: 409, json: { message: 'Fictional interrupted required current read.' } });
        return route.fallback();
    });
    await work(office).getByRole('button', { name: label, exact: true }).click();
    const retry = work(office).getByRole('button', { name: 'Retry original casework save', exact: true }); await expect(retry).toBeEnabled();
    await expect(work(office).getByRole('button', { name: 'Discard casework draft', exact: true })).toBeDisabled();
    await office.keyboard.press('Escape'); await expect(retry).toBeVisible(); await retry.click(); await expect(work(office)).toContainText('save was accepted');
    failRead = false; await retry.press('Enter'); await expect(retry).toBeHidden(); expect(attempts).toBe(3);
    await office.unroute(pattern); await office.unroute(currentPattern); return { command, result };
}
async function finish(page, s) {
    const before = await facts(page), reviewed = await json(s.office, s.base + 'decision/review/', { decision: 'accept', reason: 'Fictional saved checklist independently verified.', documents: [] }, staff);
    expect(reviewed.checklist).toMatchObject({ required: true, ready: true }); expect(await facts(page)).toEqual(before);
    await json(s.office, s.base + 'decision/commit/', { review_token: reviewed.review_token }, staff);
    const offer = await json(s.office, s.base + 'offer/review/', { action: 'issue', title: 'Fictional checklist-complete offer', message: 'Fictional reviewed initial intake.', respond_by: '', reason: 'Fictional separate required letter.' }, staff);
    await json(s.office, s.base + 'offer/commit/', { review_token: offer.review_token }, staff);
    await page.reload();
    const acceptedRow = page.getByRole('row').filter({ has: page.getByText('Accepted', { exact: true }) });
    await acceptedRow.getByRole('button', { name: /^Next steps for / }).click();
    await expect(guidance(page)).toContainText('Admission accepted');
    await expect(guidance(page).getByRole('link', { name: 'Check registration options', exact: true })).toHaveCount(0);
    await acceptedRow.getByRole('button', { name: /^Admission offer for / }).click();
    await page.getByRole('button', { name: 'Accept offer', exact: true }).click();
    await page.getByRole('button', { name: 'Review', exact: true }).click(); await page.getByRole('button', { name: 'Confirm', exact: true }).click();
    await expect(page.getByText('Offer accepted', { exact: true })).toBeVisible();
    await guidance(page).getByRole('button', { name: 'Reload next steps', exact: true }).click();
    await expect(guidance(page)).toContainText('Your offer response is recorded.');
    await expect(guidance(page).getByRole('link', { name: 'Check registration options', exact: true })).toHaveCount(0);
    const matriculation = await json(s.office, s.base + 'matriculate/review/', { reason: 'Fictional separate initial student creation.' }, staff);
    await json(s.office, s.base + 'matriculate/commit/', { review_token: matriculation.review_token }, staff, 201);
    await guidance(page).getByRole('button', { name: 'Reload next steps', exact: true }).click();
    await expect(guidance(page)).toContainText('Matriculation complete');
    const registration = guidance(page).getByRole('link', { name: 'Check registration options', exact: true });
    const destination = '/portal/student/registration/?term=' + s.ids.term;
    await expect(registration).toHaveAttribute('href', destination);
    await page.route(`**/applications/${s.application}/next-steps/`, async route => {
        const data = await (await route.fetch()).json();
        await route.fulfill({ json: { ...data, registration_term_id: s.ids.program } });
    }, { times: 1 });
    await guidance(page).getByRole('button', { name: 'Reload next steps' }).click();
    await expect(guidance(page)).toContainText('could not verify the entry term');
    await expect(registration).toHaveCount(0);
    await guidance(page).getByRole('button', { name: 'Reload next steps' }).click();
    await expect(registration).toHaveAttribute('href', destination);
    await registration.press('Enter');
    expect((await facts(page)).credits).toBe(0);
    await register(page, s.ids.term);
    const current = await facts(page); expect(current).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 }); return current;
}
test('a lost admissions deletion can be retried without removing a replacement update or changing the application', async ({ page }) => {
    const s = await setup(page, false, true);
    const saved = await recover(s.office, `**${s.base}casework/`, `**${s.base}casework/`, 'Save casework');
    const endpoint = '/portal/api/admissions-updates/';
    const notice = (await json(page, endpoint)).items.find(item => item.application_id === s.application);
    const writes = [];
    await page.route(`**${endpoint}${notice.id}/delete/`, async route => {
        writes.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        if (writes.length > 1) return route.continue();
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.abort('failed');
    });
    await page.goto('/portal/admissions-updates/');
    await page.getByRole('button', { name: 'Delete update', exact: true }).click();
    await expect(page.getByText(/Deletion could not be confirmed/)).toBeFocused();
    expect((await json(page, endpoint)).items).toEqual([]);
    const command = { ...saved.command, version: 1, claim: 'keep',
        values: { ...saved.command.values, next_step: 'Fictional new instructions after deletion.' } };
    await json(s.office, s.base + 'casework/', command, staff);
    const replacement = (await json(page, endpoint)).items[0];
    expect(replacement.id).not.toBe(notice.id);
    await page.getByRole('button', { name: 'Retry deleting this update', exact: true }).press('Enter');
    await expect(page.getByText('Admission update deleted.', { exact: true })).toBeFocused();
    expect(writes).toEqual(Array(2).fill({ application_id: s.application, revision: notice.revision }));
    expect((await json(page, endpoint)).items).toEqual([replacement]);
    expect(await facts(page)).toEqual(s.baseline);
});

test('uncertain casework reaches private owner guidance, completed readiness, fresh admission and charged registration while older working retries remain superseded', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page, false, true);
    const saved = await recover(s.office, `**${s.base}casework/`, `**${s.base}casework/`, 'Save casework');
    expect((await json(s.office, s.base + 'casework/', undefined, staff)).case.version).toBe(1); expect(await facts(page)).toEqual(s.baseline);
    const before = await json(page, '/portal/api/admissions-updates/'); await json(s.office, s.base + 'casework/', saved.command, staff);
    expect(await json(page, '/portal/api/admissions-updates/')).toEqual(before);
    const updateNotice = before.items.find(item => item.application_id === s.application);
    const readPath = '/portal/api/admissions-updates/' + updateNotice.id + '/read/';
    const writes = [];
    await page.route('**' + readPath, async route => {
        writes.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        if (writes.length > 1) return route.continue();
        const saved = await route.fetch(); expect(saved.status()).toBe(200);
        await route.abort('failed');
    });
    await page.goto('/portal/admissions-updates/');
    const readUpdate = page.getByRole('button', { name: 'Read update', exact: true }).first();
    const detail = page.getByRole('region', { name: 'Admissions update details' });
    for (const field of ['program_id', 'entry_term_id']) {
        await page.route(`**/applications/${s.application}/next-steps/`, async route => {
            const data = await (await route.fetch()).json();
            expect(data[field]).toBe(updateNotice[field]);
            await route.fulfill({ json: { ...data, [field]: s.application } });
        }, { times: 1 });
        await readUpdate.press('Enter');
        await expect(detail.getByRole('alert')).toBeFocused();
        await expect(detail).toContainText('Choose Refresh updates');
        await expect(detail).not.toContainText('Fictional owner handoff');
        await expect(detail.getByRole('link', { name: 'View application' })).toHaveCount(0);
        expect(writes).toEqual([]);
        expect(await json(page, '/portal/api/admissions-updates/')).toEqual(before);
        const reloaded = page.waitForResponse(response => response.url().includes('/admissions-updates/?include_read='));
        await page.getByRole('button', { name: 'Refresh updates', exact: true }).press('Enter');
        await reloaded;
        await expect(detail).toBeHidden();
    }
    await readUpdate.press('Enter');
    await expect(detail).toContainText('read status could not be confirmed');
    await detail.getByRole('button', { name: 'Try again', exact: true }).press('Enter');
    await expect(detail).toContainText('Update marked read');
    expect(writes).toEqual(Array(2).fill({ application_id: s.application, revision: updateNotice.revision }));
    expect((await json(page, '/portal/api/admissions-updates/')).unread_count).toBe(0);
    const specific = page.waitForResponse('**/portal/api/applications/?application=' + s.application);
    await detail.getByRole('link', { name: 'View application', exact: true }).press('Enter');
    const selected = await (await specific).json();
    expect(selected.items.map(item => item.id)).toEqual([s.application]);
    await expect(page.getByRole('heading', { name: 'Your applications', exact: true })).toBeFocused();
    expect(new URL(page.url()).hash).toBe('');
    await page.getByRole('button', { name: /^Next steps for / }).click();
    await expect(guidance(page)).toContainText('Fictional owner handoff before admission.'); await expect(guidance(page)).toContainText('Received');
    await expect(guidance(page)).not.toContainText('restricted checklist review');
    const owner = await json(page, `/portal/api/applications/${s.application}/next-steps/`); expect(JSON.stringify(owner)).not.toContain('restricted checklist review');
    expect((await post(s.office, s.base + 'decision/review/', { decision: 'accept', reason: 'Fictional received-only refusal.', documents: [] }, staff)).status()).toBe(422);
    await work(s.office).locator('details > summary').filter({ hasText: 'Fictional institution-reviewed requirement' }).click();
    await work(s.office).getByLabel('Progress', { exact: true }).selectOption('complete'); await work(s.office).getByRole('button', { name: 'Save casework', exact: true }).click();
    await expect(work(s.office)).toContainText('The saved checklist is ready');
    await page.route(`**/portal/api/applications/${s.application}/next-steps/`, route => route.fulfill({ status: 503, json: { message: 'Fictional private read interruption.' } }));
    await guidance(page).getByRole('button', { name: 'Reload next steps', exact: true }).click(); await expect(guidance(page)).toContainText('could not be loaded');
    await expect(guidance(page)).not.toContainText('Fictional owner handoff'); await page.unroute(`**/portal/api/applications/${s.application}/next-steps/`);
    await guidance(page).getByRole('button', { name: 'Reload next steps', exact: true }).click(); await expect(guidance(page).getByText('Complete', { exact: true })).toBeVisible();
    const registered = await finish(page, s); await json(s.office, s.base + 'casework/', saved.command, staff, 409); expect(await facts(page)).toEqual(registered);
    expect((await post(page, s.base + 'casework/', saved.command)).status()).toBe(403);
    expect((await post(s.office, s.base + 'casework/', saved.command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(`/portal/api/applications/${s.application}/next-steps/`, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await facts(page)).toEqual(registered);
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice', exact: true });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const afterPrivacy = await facts(page);
    const review = await json(s.office, s.base + 'review/', undefined, staff);
    expect(Object.keys(review.submission)).toEqual(['id']);
    expect(review.linked_student_id).toBe((await json(page, '/portal/api/me/')).students[0].id);
    const noticeRead = s.office.waitForResponse('**/directory-privacy/?person_id=' + s.ids.person);
    await officeView(s.office);
    const response = await noticeRead;
    expect((await response.json()).student_id).toBe(review.linked_student_id);
    const notice = s.office.getByRole('region', { name: 'Student directory privacy', exact: true });
    await expect(notice).toContainText('FERPA directory restriction recorded');
    await s.office.goto('/admin/workspace/applications/');
    await s.office.locator('#directory-create').click();
    const drawer = s.office.locator('#drawer-body');
    const people = drawer.getByRole('searchbox', { name: 'Search people options' });
    await people.fill('Browser Student');
    await people.press('Enter');
    const read = s.office.waitForResponse('**/sis/people/' + s.ids.person + '/admissions/directory-privacy/');
    await drawer.getByRole('combobox', { name: 'Person', exact: true }).selectOption(s.ids.person);
    const intake = await read;
    expect(intake.headers()['cache-control']).toContain('no-store');
    expect(intake.headers()['phpdebugbar-id']).toBeUndefined();
    expect((await intake.json()).student_id).toBe(review.linked_student_id);
    await expect(notice).toContainText('FERPA directory restriction recorded');
    expect(await facts(page)).toEqual(afterPrivacy);
    expect(s.errors).toEqual([]);
    await s.office.close();
});
test('reusable checklist recovery preserves the separate unsaved casework before deliberate student readiness and registration', async ({ page }) => {
    test.setTimeout(150000); const s = await setup(page, true);
    await work(s.office).getByText('Reusable checklists', { exact: true }).click(); await work(s.office).getByRole('button', { name: 'Create preset from draft', exact: true }).click();
    await work(s.office).getByLabel('Preset name', { exact: true }).fill('Fictional independently reusable checklist');
    const saved = await recover(s.office, '**/sis/admissions/checklists/*/', true, 'Save preset');
    expect(JSON.stringify(saved.command)).not.toContain('restricted checklist review'); expect(saved.command.values.items[0]).not.toHaveProperty('status');
    expect((await json(s.office, s.base + 'casework/', undefined, staff)).case.version).toBe(0);
    await expect(work(s.office).getByLabel('Private staff notes', { exact: true })).toHaveValue('Fictional restricted checklist review note.'); expect(await facts(page)).toEqual(s.baseline);
    await work(s.office).getByRole('button', { name: 'Back to checklist draft', exact: true }).click();
    await json(s.office, s.base + 'casework/', { version: 0, claim: 'keep', assignee_id: null, values: {
        office: 'Fictional newer colleague office', work_status: 'open', follow_up_on: '', private_notes: 'Fictional newer private review.',
        next_step: 'Fictional newer colleague next step.', items: [],
    } }, staff);
    await work(s.office).getByLabel('Progress', { exact: true }).selectOption('complete');
    await work(s.office).getByRole('button', { name: 'Save casework', exact: true }).click(); await expect(work(s.office)).toContainText('Your draft is retained');
    await work(s.office).getByRole('button', { name: 'Refresh saved casework', exact: true }).click();
    await expect(work(s.office).getByLabel('Private staff notes', { exact: true })).toHaveValue('Fictional restricted checklist review note.');
    await work(s.office).getByText('Current saved values', { exact: true }).click(); await expect(work(s.office)).toContainText('Fictional newer private review.');
    await work(s.office).getByText('Routing & next steps', { exact: true }).click();
    await work(s.office).getByLabel('Office shown to applicant', { exact: true }).fill('Fictional newer colleague office');
    await work(s.office).getByRole('button', { name: 'Save casework', exact: true }).click();
    await expect(work(s.office)).toContainText('The saved checklist is ready');
    const registered = await finish(page, s); expect(await facts(page)).toEqual(registered); expect(s.errors).toEqual([]); await s.office.close();
});

test('genuine follow-up pages recover their exact cursor and selected case before readiness, admission and billed registration', async ({ page }) => {
    test.setTimeout(240000); const s = await setup(page, false, true), office = s.office;
    const savedRequest = office.waitForRequest(r => r.url().endsWith(s.base + 'casework/') && r.method() === 'POST');
    await work(office).getByRole('button', { name: 'Save casework', exact: true }).click();
    const originalSave = payload(await savedRequest);
    await expect(work(office).getByRole('button', { name: 'Save casework', exact: true })).toBeEnabled();
    expect((await json(office, s.base + 'casework/', undefined, staff)).case.version).toBe(1);
    const person = (await json(page, '/portal/api/me/')).person.id;
    for (let n = 0; n < 20; n++) {
        const operation = await json(office, '/sis/ui/operation-id/', undefined, staff);
        const app = await json(office, '/sis/applications/', { application_id: operation.id, person_id: person,
            program_id: s.ids.program, entry_term_id: s.ids.term }, staff, 201);
        await json(office, `/sis/applications/${app.id}/casework/`, { version: 0, claim: 'me', assignee_id: null,
            values: { office: 'Fictional additional admissions work', work_status: 'open', follow_up_on: '',
                private_notes: 'Fictional other case; excluded from queue responses.', next_step: '', items: [] } }, staff);
    }
    const before = await facts(page), path = '/sis/admissions/follow-ups/'; let lost = true; const reads = [];
    await office.route('**' + path + '?**', async route => {
        reads.push(Object.fromEntries(new URL(route.request().url()).searchParams));
        const response = await route.fetch(); expect(response.status()).toBe(200);
        const result = await response.json(); expect(JSON.stringify(result)).not.toContain('excluded from queue');
        if (lost && new URL(route.request().url()).searchParams.has('after')) { lost = false; return route.abort('failed'); }
        return route.fulfill({ response });
    });
    await office.getByRole('button', { name: 'Close record', exact: true }).click();
    await workspaceTool(office, 'Open admissions follow-up queue');
    await expect(office.locator('[data-admission-queue-row]')).toHaveCount(20);
    const privacy = office.waitForResponse('**/sis/applications/*/directory-privacy/');
    await office.getByRole('button', { name: /Check directory privacy for/ }).first().press('Enter');
    const response = await privacy;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await response.json()).toEqual({ application_id: new URL(response.url()).pathname.split('/')[3],
        person_id: person, student_id: null });
    await expect(office.getByText('No student record is linked to this applicant.')).toBeVisible();
    await office.getByRole('button', { name: 'Next', exact: true }).click();
    await expect(office.getByRole('region', { name: 'Student directory privacy' })).toHaveCount(0);
    await expect(office.getByRole('button', { name: 'Retry queue page', exact: true })).toBeVisible();
    await office.getByLabel('Assignment', { exact: true }).selectOption('unassigned');
    await office.getByRole('button', { name: 'Retry queue page', exact: true }).click();
    await expect(office.locator('[data-admission-queue-row]')).toHaveCount(1);
    expect(reads.at(-1)).toEqual(reads.at(-2)); const accepted = reads.at(-1);
    await office.getByRole('button', { name: 'Open application', exact: true }).click();
    await expect(office.getByLabel('Answer version', { exact: true })).toBeEnabled();
    await office.getByRole('button', { name: 'Back to follow-up queue', exact: true }).click();
    await expect(office.locator('[data-admission-queue-row]')).toBeFocused(); expect(reads.at(-1)).toEqual(accepted);
    await expect(office.getByLabel('Assignment', { exact: true })).toHaveValue('unassigned');
    expect(await facts(page)).toEqual(before);
    await office.getByRole('button', { name: 'Open application', exact: true }).click();
    await expect(office.getByLabel('Answer version', { exact: true })).toBeEnabled();
    await office.getByRole('button', { name: 'Checklist & follow-up', exact: true }).click();
    await work(office).locator('details > summary').filter({ hasText: 'Fictional institution-reviewed requirement' }).click();
    await work(office).getByLabel('Progress', { exact: true }).selectOption('complete');
    await work(office).getByText('Routing & next steps', { exact: true }).click();
    await work(office).getByLabel('Casework status', { exact: true }).selectOption('done');
    await work(office).getByRole('button', { name: 'Save casework', exact: true }).click();
    await expect(work(office)).toContainText('The saved checklist is ready');
    await office.getByRole('button', { name: 'Back to follow-up queue', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('The selected work is no longer on this page');
    await expect(office.locator('[data-admission-queue-row]')).toHaveCount(0); expect(reads.at(-1)).toEqual(accepted);
    const registered = await finish(page, s);
    await json(office, s.base + 'casework/', originalSave, staff, 409); expect(await facts(page)).toEqual(registered);
    await office.unroute('**' + path + '?**');
    await office.getByRole('button', { name: 'Close record', exact: true }).click();
    await workspaceTool(office, 'Open admissions follow-up queue'); await expect(office.locator('[data-admission-queue-row]')).toHaveCount(20);
    let arrive, release; const held = new Promise(resolve => { arrive = resolve; }), gate = new Promise(resolve => { release = resolve; });
    let hold = true;
    await office.route('**' + path + '?**', async route => {
        if (!hold) return route.continue(); hold = false;
        const response = await route.fetch(); expect(response.status()).toBe(200); arrive(); await gate; return route.fulfill({ response });
    });
    await office.getByRole('button', { name: 'Refresh accepted page', exact: true }).click(); await held;
    await page.request.post('/fixture/admission-evidence-authority/?manage=1');
    await office.getByRole('button', { name: 'Back to Admissions', exact: true }).click();
    await workspaceTool(office, 'Open admissions follow-up queue');
    await expect(office.locator('#drawer-body')).toContainText('Private admissions queue details and filters have been cleared');
    const replied = office.waitForResponse(r => new URL(r.url()).pathname === path && r.status() === 200); release(); await replied;
    await expect(office.locator('[data-admission-queue-row]')).toHaveCount(0);
    expect(await facts(page)).toEqual(registered); expect(s.errors).toEqual([]);
});

test('applicant follows the current required checklist item until the office records receipt', async ({ page }) => {
    const s = await setup(page);
    const route = '/portal/api/applications/' + s.application + '/next-steps/';
    const { today } = await json(page, route);
    const office = work(s.office);
    await office.getByLabel('Progress', { exact: true }).selectOption('pending');
    await office.getByLabel('Due on', { exact: true }).fill(today);
    const save = async () => {
        const response = s.office.waitForResponse(r => r.url().endsWith(s.base + 'casework/') && r.request().method() === 'POST');
        await office.getByRole('button', { name: 'Save casework', exact: true }).click();
        expect((await response).ok()).toBe(true);
    };
    await save();
    await page.getByRole('button', { name: /^Next steps for / }).press('Enter');
    const owner = guidance(page);
    await expect(owner).toContainText('due today (' + today + ')');
    const next = owner.getByRole('button', { name: /^Review pending item:/ });
    await next.press('Enter');
    await expect(owner.getByRole('heading', { name: 'Fictional institution-reviewed requirement' })).toBeFocused();
    await owner.getByRole('button', { name: 'Return to pending requirements' }).press('Enter');
    await expect(next).toBeFocused();
    await owner.getByRole('button', { name: 'Review checklist questions' }).press('Enter');
    const topic = page.getByLabel('What needs attention?', { exact: true });
    await expect(topic).toBeFocused();
    await expect(topic).toHaveValue('checklist');
    await next.press('Enter');
    const reviewed = (await json(page, route)).items.find(item => item.label === 'Fictional institution-reviewed requirement');
    await office.locator('details > summary').filter({ hasText: 'Fictional institution-reviewed requirement' }).click();
    await office.getByLabel('Progress', { exact: true }).selectOption('received');
    await save();
    await owner.getByRole('button', { name: 'Reload next steps' }).press('Enter');
    await expect(owner).toContainText('Admissions marked this item received.');
    await expect(next).toHaveCount(0);
    await expect(owner.getByRole('heading', { name: 'Fictional institution-reviewed requirement' })).toBeFocused();
    const received = (await json(page, route)).items.find(item => item.label === reviewed.label);
    expect(received).toMatchObject({ reference: reviewed.reference, status: 'received' });
    expect(received).not.toHaveProperty('key');
    await expect(owner).not.toContainText('restricted checklist review');
    expect((await json(page, route)).application_status).toBe('submitted');
    expect(await facts(page)).toEqual(s.baseline);
    expect(s.errors).toEqual([]);
});
