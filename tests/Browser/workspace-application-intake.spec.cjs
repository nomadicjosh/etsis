const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => `01K000000000000000000000${String(n).padStart(2, '0')}`;
const program = '01K00000000000000000000001', term = '01K00000000000000000000002', person = '01K00000000000000000000003';
const formId = '01K00000000000000000000008', receipt = '01K00000000000000000000009', application = '01K00000000000000000000010';
const fields = [
    { key: 'goals', label: 'Your plans', type: 'textarea', required: true, settings: { max_length: 100 } },
    { key: 'previous', label: 'Previous college?', type: 'checkbox' },
    { key: 'college', label: 'Previous college name', type: 'text', show_when: { condition: 'AND', rules: [{ id: 'previous', operator: 'equal', value: true }] } },
    { key: 'credits', label: 'Previous credits', type: 'number' },
    { key: 'optional', label: 'Optional information', type: 'text' },
];
const layout = [
    { key: 'plans', label: 'Your next chapter', help: 'A fictional application.', columns: [['goals']] },
    { key: 'history', label: 'Previous learning', columns: [['previous', 'college'], ['credits', 'optional']] },
];
async function fixture(page, { student = null, answerId = receipt, holdAnswers = null } = {}) {
    const writes = [], errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        let json = {};
        if (['/sis/imports/notices/', '/sis/moodle/grade-imports/notices/'].includes(path)) json = { items: [], next_after: null };
        else if (path === '/sis/ui/metrics/') json = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/')) {
            const source = path.split('/')[4];
            json = { items: source === 'people' ? [
                { id: person, given_name: 'Fictional', family_name: 'Applicant', institutional_id: 'S-FICTIONAL' },
                { id: id(55), given_name: 'Other', family_name: 'Applicant', institutional_id: 'S-OTHER' },
            ]
                : source === 'programs' ? [{ id: program, code: 'DIP.ART', title: 'Studio Arts' }]
                    : source === 'terms' ? [{ id: term, code: '26/FA' }]
                        : source === 'applications' ? [{ id: application, given_name: 'Fictional', family_name: 'Applicant', status: 'submitted' }] : [], next_after: null };
        } else if (path.endsWith('/admissions/directory-privacy/')) {
            const owner = path.split('/')[3];
            json = { person_id: owner, student_id: null };
        } else if (path.includes('/service-fees/prepare/')) json = { required: false, fee_id: null, cleared: true };
        else if (path === `/sis/forms/programs/${program}/active/`) {
            json = { id: formId, name: 'Studio Arts application', application_program_id: program, submission_id: receipt, fields, layout };
        } else if (path === `/sis/forms/${formId}/submissions/`) {
            expect(req.headers()['x-csrf-token']).toBe('fictional-test-token');
            writes.push(JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')));
            json = { id: application, submission_id: receipt, status: 'submitted' };
        } else if (student && path === `/sis/students/${student}/directory-privacy/`) {
            expect(new URL(req.url()).searchParams.get('person_id')).toBe(person);
            json = { student_id: student, person_id: person, name: 'Fictional Applicant', institutional_id: 'S-FICTIONAL',
                directory_sharing_restricted: false, status: 'restricted', as_of: '2026-11-20', timezone: 'UTC' };
        } else if (path === `/sis/applications/${application}/answers/`) {
            if (holdAnswers) await holdAnswers;
            json = { application_id: application, submission_id: answerId, form: { id: formId, name: 'Original Arts application', fields, layout },
                answers: { goals: '<img src=x onerror=alert(1)>\nOriginal retained answer', previous: false, college: 'Recorded at submission', credits: 0, unlisted: 'Do not show unlisted answers' },
                versions: [], can_revise: false, can_request: false };
        } else if (path === `/sis/applications/${application}/review/`) {
            json = {
                application: { id: { value: application }, status: 'submitted' },
                person: { id: { value: person }, givenName: 'Fictional', familyName: 'Applicant', institutionalId: { value: 'S-FICTIONAL' } },
                labels: { program_code: 'DIP.ART', program_title: 'Studio Arts', term_code: '26/FA' },
                submission: { id: receipt }, ...(student ? { linked_student_id: student } : {}),
            };
        } else throw new Error(`Unexpected request: ${path}`);
        await route.fulfill({ json, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="applications"]').click();
    return { writes, errors };
}
async function accessible(page) {
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => ({ id: item.id, nodes: item.nodes.map(node => node.target) }))).toEqual([]);
}

test('staff-assisted intake retains context and reviews answers before one protected submission', async ({ page }) => {
    const { writes, errors } = await fixture(page);
    await page.locator('#directory-create').click();
    const body = page.locator('#drawer-body');
    await body.getByRole('combobox', { name: 'Person', exact: true }).selectOption(person);
    await body.getByRole('combobox', { name: 'Academic program', exact: true }).selectOption(program);
    await body.getByRole('combobox', { name: 'Entry term', exact: true }).selectOption(term);
    await body.getByRole('button', { name: 'Open program application' }).click();
    await expect(body).toContainText('Fictional Applicant · S-FICTIONAL');
    await expect(body).toContainText('DIP.ART · Studio Arts');
    await expect(body).toContainText('26/FA');
    await body.getByRole('textbox', { name: 'Your plans', exact: true }).fill('Study fictional art.');
    await body.getByRole('button', { name: 'Review answers', exact: true }).click();
    await expect(body.getByRole('heading', { name: 'Review your answers' })).toBeFocused();
    await expect(body.locator('.application-answer-review')).toContainText('Study fictional art.');
    expect(writes).toHaveLength(0);
    await body.getByRole('button', { name: 'Edit answers' }).click();
    await expect(body.getByRole('textbox', { name: 'Your plans', exact: true })).toHaveValue('Study fictional art.');
    await body.getByRole('textbox', { name: 'Your plans', exact: true }).fill('A revised fictional plan.');
    await body.getByRole('button', { name: 'Review answers', exact: true }).click();
    await accessible(page);
    await body.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(body).toContainText('has been submitted');
    expect(writes).toEqual([{ submission_id: receipt, person_id: person, program_id: program, entry_term_id: term,
        answers: { goals: 'A revised fictional plan.', previous: false } }]);
    expect(errors).toEqual([]);
});

test('admissions read retains original sections, values and plain text without reevaluating conditional answers', async ({ page }) => {
    const { writes, errors } = await fixture(page);
    await page.getByRole('button', { name: 'Fictional Applicant', exact: true }).click();
    const body = page.locator('#drawer-body'), review = body.locator('.application-answer-review');
    await expect(body.getByRole('heading', { name: 'Original Arts application' })).toBeVisible();
    await expect(review.getByRole('group', { name: 'Your next chapter' })).toBeVisible();
    await expect(review.locator('.application-columns[data-columns="2"]')).toBeVisible();
    await expect(review.locator('[data-answer-key="previous"] dd')).toHaveText('No');
    await expect(review.locator('[data-answer-key="credits"] dd')).toHaveText('0');
    await expect(review.locator('[data-answer-key="college"] dd')).toHaveText('Recorded at submission');
    await expect(review.locator('[data-answer-key="optional"] dd')).toHaveText('No answer provided');
    await expect(review).toContainText('<img src=x onerror=alert(1)>');
    await expect(review.locator('img, input, textarea')).toHaveCount(0);
    await expect(review).not.toContainText('Do not show unlisted answers');
    await accessible(page);
    await page.screenshot({ path: 'test-results/application-staff-review-desktop.png' });
    await page.setViewportSize({ width: 320, height: 800 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(await review.locator('.application-columns[data-columns="2"]').evaluate(element => getComputedStyle(element).gridTemplateColumns.split(' ').length)).toBe(1);
    await accessible(page);
    await review.getByRole('group', { name: 'Previous learning' }).scrollIntoViewIfNeeded();
    await page.screenshot({ path: 'test-results/application-staff-review-mobile.png' });
    expect(writes).toHaveLength(0);
    expect(errors).toEqual([]);
});

test('returning to application setup retains selections and resumes the same unfinished answers', async ({ page }) => {
    const { writes, errors } = await fixture(page); await page.locator('#directory-create').click();
    const body = page.locator('#drawer-body');
    await body.getByRole('combobox', { name: 'Person', exact: true }).selectOption(person);
    await body.getByRole('combobox', { name: 'Academic program', exact: true }).selectOption(program);
    await body.getByRole('combobox', { name: 'Entry term', exact: true }).selectOption(term);
    await body.getByRole('button', { name: 'Open program application' }).click();
    await body.getByRole('textbox', { name: 'Your plans', exact: true }).fill('Unsaved fictional application plans.');
    await body.getByRole('button', { name: 'Back to application setup', exact: true }).click();
    await expect(body.getByRole('combobox', { name: 'Academic program', exact: true })).toHaveValue(program);
    await body.getByRole('button', { name: 'Open program application' }).click();
    await expect(body.getByRole('textbox', { name: 'Your plans', exact: true })).toHaveValue('Unsaved fictional application plans.');
    expect(writes).toHaveLength(0); expect(errors).toEqual([]);
});
test('application setup has grouped applicant and intake fields with phone and enlarged-text reflow', async ({ page }) => {
    const { writes, errors } = await fixture(page); await page.locator('#directory-create').click();
    await expect(page.getByRole('group', { name: 'Applicant', exact: true })).toBeVisible(); await expect(page.getByRole('group', { name: 'Program & intake', exact: true })).toBeVisible();
    await expect(page.locator('#record-drawer')).not.toHaveClass(/showing|hiding/);
    await expect(page.getByRole('combobox', { name: 'Person', exact: true })).toBeVisible();
    await page.screenshot({ path: '/tmp/etsis-admission-start-desktop.png', animations: 'disabled' });
    await page.setViewportSize({ width: 320, height: 800 }); await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true); await accessible(page);
    await page.getByRole('group', { name: 'Program & intake', exact: true }).scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-admission-start-phone.png' });
    await page.getByRole('button', { name: 'Back to Admissions', exact: true }).click(); await expect(page.locator('#record-drawer')).toBeHidden();
    expect(writes).toHaveLength(0); expect(errors).toEqual([]);
});

test('changing the intake selection starts fresh answers instead of copying another program draft', async ({ page }) => {
    const { writes, errors } = await fixture(page); const otherProgram = id(91);
    await page.route('**/sis/ui/data/programs/', route => route.fulfill({ json: { items: [
        { id: program, code: 'DIP.ART', title: 'Studio Arts' }, { id: otherProgram, code: 'ARTS-UG', title: 'Fictional Arts' },
    ], next_after: null } }));
    await page.route(`**/sis/forms/programs/${otherProgram}/active/`, route => route.fulfill({ json: {
        id: id(92), name: 'Fictional other program application', application_program_id: otherProgram, submission_id: id(93),
        fields: [{ key: 'goals', label: 'New program plans', type: 'textarea', required: true, settings: {} }], layout: [],
    } }));
    await page.locator('#directory-create').click(); const body = page.locator('#drawer-body');
    await body.getByRole('combobox', { name: 'Person', exact: true }).selectOption(person);
    await body.getByRole('combobox', { name: 'Academic program', exact: true }).selectOption(program);
    await body.getByRole('combobox', { name: 'Entry term', exact: true }).selectOption(term);
    await body.getByRole('button', { name: 'Open program application' }).click();
    await body.getByRole('textbox', { name: 'Your plans', exact: true }).fill('Original private fictional draft.');
    await body.getByRole('button', { name: 'Back to application setup', exact: true }).click();
    await body.getByRole('combobox', { name: 'Academic program', exact: true }).selectOption(otherProgram);
    await body.getByRole('button', { name: 'Open program application' }).click();
    await expect(body.getByRole('textbox', { name: 'New program plans', exact: true })).toHaveValue('');
    await expect(body).not.toContainText('Original private fictional draft.'); expect(writes).toHaveLength(0); expect(errors).toEqual([]);
});
test('a denied application-form response after closing leaves the workspace free of stale errors', async ({ page }) => {
    const { writes, errors } = await fixture(page); await page.locator('#directory-create').click(); const body = page.locator('#drawer-body');
    await body.getByRole('combobox', { name: 'Person', exact: true }).selectOption(person);
    await body.getByRole('combobox', { name: 'Academic program', exact: true }).selectOption(program);
    await body.getByRole('combobox', { name: 'Entry term', exact: true }).selectOption(term);
    let release, start; const pending = new Promise(resolve => { start = resolve; }); const held = new Promise(resolve => { release = resolve; });
    await page.route(`**/sis/forms/programs/${program}/active/`, async route => { start(); await held; await route.fulfill({ status: 403, json: { error: 'Fictional denied form.' } }); });
    await body.getByRole('button', { name: 'Open program application' }).click(); await pending;
    await page.getByRole('button', { name: 'Close record', exact: true }).click(); await expect(page.locator('#record-drawer')).toBeHidden();
    const finished = page.waitForResponse(response => response.url().endsWith(`/programs/${program}/active/`)); release(); await finished;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(page.locator('#workspace-alert')).toBeHidden(); await expect(page.locator('#record-drawer')).toBeHidden(); expect(writes).toHaveLength(0); expect(errors).toEqual([]);
});

test('staff can reopen an original intake receipt by person after closing the drawer', async ({ page }) => {
    const { writes, errors } = await fixture(page);
    const lookups = [];
    await page.route('**/sis/form-submissions/receipt/', route => {
        const request = route.request();
        expect(request.headers()['x-csrf-token']).toBe('fictional-test-token');
        lookups.push(JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')));
        return route.fulfill({ json: { submission_id: receipt, id: application, program_code: 'OLD.ART',
            entry_term_code: 'OLD/FA', recorded_at: '2026-02-04T15:00:00Z' } });
    });
    const body = page.locator('#drawer-body');
    for (let attempt = 0; attempt < 2; ++attempt) {
        await page.locator('#directory-create').click();
        await body.getByRole('combobox', { name: 'Person', exact: true }).selectOption(person);
        await body.locator('summary').filter({ hasText: 'Find submission receipt' }).press('Enter');
        const input = body.getByRole('textbox', { name: 'Application submission reference' });
        await expect(input).toHaveValue('');
        await input.fill(receipt.toLowerCase());
        await input.press('Enter');
        await expect(body.getByRole('heading', { name: 'Application submission confirmed' })).toBeVisible();
        await expect(body).toContainText('OLD.ART / OLD/FA');
        await expect(body).not.toContainText('Original retained answer');
        if (attempt) await accessible(page);
        await page.getByRole('button', { name: 'Close record', exact: true }).click();
        await expect(page.locator('#record-drawer')).toBeHidden();
    }
    expect(lookups).toEqual(Array(2).fill({ submission_id: receipt, person_id: person }));
    expect(writes).toHaveLength(0);
    expect(errors).toEqual([]);
});

test('staff application privacy binds both references and a mismatched answer never displays', async ({ page }) => {
    let release;
    const holdAnswers = new Promise(resolve => { release = resolve; });
    const { errors } = await fixture(page, { student: id(44), answerId: id(45), holdAnswers });
    await page.getByRole('button', { name: 'Fictional Applicant', exact: true }).click();
    const body = page.locator('#drawer-body');
    await expect(body.getByRole('region', { name: 'Student directory privacy', exact: true }))
        .toContainText('FERPA directory restriction recorded');
    release();
    await expect(body.getByText(/Private workflow details have been cleared/)).toBeVisible();
    await expect(body).not.toContainText('FERPA directory restriction recorded');
    await expect(page.locator('#drawer-title')).not.toContainText('Fictional Applicant');
    await expect(body.locator('.application-answer-review')).toHaveCount(0);
    await expect(body).not.toContainText('Original retained answer');
    await expect(body.getByRole('button', { name: 'Application answers', exact: true })).toHaveCount(0);
    expect(errors).toEqual([]);
});

test('changing applicant clears hidden answers and ignores a late directory notice', async ({ page }) => {
    const { writes, errors } = await fixture(page);
    await page.locator('#directory-create').click();
    const body = page.locator('#drawer-body');
    const applicant = body.getByRole('combobox', { name: 'Person', exact: true });
    const path = '**/sis/people/' + person + '/admissions/directory-privacy/';
    let release;
    const waiting = new Promise(resolve => { release = resolve; });
    await page.route(path, async route => {
        await waiting;
        return route.fulfill({ json: { student_id: id(44), person_id: person, name: 'Earlier fictional student',
            institutional_id: 'S-FICTIONAL', directory_sharing_restricted: false, status: 'restricted',
            as_of: '2026-11-20', timezone: 'UTC' } });
    }, { times: 1 });
    const started = page.waitForRequest(path);
    await applicant.selectOption(person);
    await started;
    await body.getByRole('combobox', { name: 'Academic program', exact: true }).selectOption(program);
    await body.getByRole('combobox', { name: 'Entry term', exact: true }).selectOption(term);
    await body.getByRole('button', { name: 'Open program application' }).click();
    await body.getByRole('textbox', { name: 'Your plans', exact: true }).fill('Fictional private plans.');
    await body.getByRole('button', { name: 'Back to application setup', exact: true }).click();
    await applicant.selectOption(id(55));
    const completed = page.waitForResponse(path);
    release();
    await (await completed).finished();
    await expect(body.locator('.application-intake')).toHaveCount(0);
    await expect(body.getByRole('region', { name: 'Student directory privacy' })).toHaveCount(0);
    await expect(body).not.toContainText('Earlier fictional student');
    await applicant.selectOption(person);
    await body.getByRole('button', { name: 'Open program application' }).click();
    await expect(body.getByRole('textbox', { name: 'Your plans', exact: true })).toHaveValue('');
    expect(writes).toEqual([]);
    expect(errors).toEqual([]);
});

for (const mismatch of ['none', 'person', 'submission']) {
    test('staff receipt verifies the selected application before loading answers, mismatch ' + mismatch, async ({ page }) => {
        const { errors, writes } = await fixture(page);
        const body = page.locator('#drawer-body');
        let reads = 0;
        page.on('request', request => { if (request.url().endsWith('/answers/')) reads++; });
        await page.route('**/sis/form-submissions/receipt/', route => route.fulfill({ json: {
            submission_id: receipt, id: application, program_code: 'OLD.ART', entry_term_code: 'OLD/FA',
            recorded_at: '2026-02-04T15:00:00Z',
        } }));
        await page.locator('#directory-create').click();
        await body.getByRole('combobox', { name: 'Person', exact: true }).selectOption(mismatch === 'person' ? id(55) : person);
        await body.locator('summary').filter({ hasText: 'Find submission receipt' }).press('Enter');
        const input = body.getByRole('textbox', { name: 'Application submission reference' });
        await input.fill(receipt);
        await input.press('Enter');
        if (mismatch === 'submission') {
            await page.route('**/sis/applications/' + application + '/review/', route => route.fulfill({ json: {
                application: { id: { value: application }, status: 'submitted' },
                person: { id: { value: person }, givenName: 'Fictional', familyName: 'Applicant', institutionalId: { value: 'S-FICTIONAL' } },
                submission: { id: id(45) },
            } }));
        }
        await body.getByRole('button', { name: 'View this application' }).press('Enter');
        if (mismatch === 'none') {
            await expect(body.locator('.application-answer-review')).toContainText('Original retained answer');
            await expect(body).toContainText('DIP.ART');
            expect(reads).toBe(1);
        } else {
            await expect(body.getByText(/Private workflow details have been cleared/)).toBeVisible();
            await expect(page.locator('#drawer-title')).not.toContainText('Fictional Applicant');
            expect(reads).toBe(0);
        }
        expect(writes).toEqual([]);
        expect(errors).toEqual([]);
    });
}

for (const fault of ['form', 'fee']) {
    test('intake refuses a mismatched ' + fault + ' before showing questions', async ({ page }) => {
        const { writes, errors } = await fixture(page);
        let quotes = 0;
        await page.route('**/service-fees/prepare/', route => {
            quotes++;
            return route.fulfill({ json: { person_id: person, required: true, cleared: true, fee_id: id(80), purpose: 'application',
                target: { program_id: program, term_id: id(81) }, applied_to: null } });
        });
        if (fault === 'form') {
            await page.route('**/sis/forms/programs/*/active/', route => route.fulfill({ json: {
                id: formId, submission_id: receipt, name: 'Wrong program', application_program_id: id(82), fields, layout,
            } }));
        }
        await page.locator('#directory-create').click();
        const body = page.locator('#drawer-body');
        await body.getByRole('combobox', { name: 'Person', exact: true }).selectOption(person);
        await body.getByRole('combobox', { name: 'Academic program', exact: true }).selectOption(program);
        await body.getByRole('combobox', { name: 'Entry term', exact: true }).selectOption(term);
        await body.getByRole('button', { name: 'Open program application' }).click();
        if (fault === 'fee') await expect(body.getByText(/Private workflow details have been cleared/)).toBeFocused();
        else await expect(page.locator('#drawer-error')).toBeVisible();
        await expect(body.locator('.application-intake')).toHaveCount(0);
        expect(quotes).toBe(fault === 'fee' ? 1 : 0);
        expect(writes).toEqual([]);
        expect(errors).toEqual([]);
    });
}

for (const outcome of ['denied', 'different person', 'closed']) {
    test('staff fee clearance retires the private draft when ' + outcome, async ({ page }) => {
        const { errors } = await fixture(page);
        const body = page.locator('#drawer-body');
        const target = { program_id: program, term_id: term };
        const fee = id(80);
        await page.route('**/service-fees/prepare/', route => route.fulfill({ json: {
            person_id: person, required: true, cleared: true, purpose: 'application', fee_id: fee, target, applied_to: null,
        } }));
        await page.locator('#directory-create').click();
        await body.getByRole('combobox', { name: 'Person', exact: true }).selectOption(person);
        await body.getByRole('combobox', { name: 'Academic program', exact: true }).selectOption(program);
        await body.getByRole('combobox', { name: 'Entry term', exact: true }).selectOption(term);
        await body.getByRole('button', { name: 'Open program application' }).click();
        await body.getByRole('textbox', { name: 'Your plans', exact: true }).fill('Original fictional private draft.');
        await body.getByRole('button', { name: 'Review answers', exact: true }).click();
        let attempts = 0, release;
        const held = new Promise(resolve => { release = resolve; });
        await page.route('**/submissions/', route => {
            attempts++;
            return route.fulfill({ status: 422, json: { errors: [{ field: 'fee', message: 'Fictional changed fee.' }] } });
        });
        const path = '**/sis/people/' + person + '/service-fees/application-clearance/';
        await page.route(path, async route => {
            await held;
            if (outcome === 'denied') return route.fulfill({ status: 403, json: {} });
            return route.fulfill({ json: { person_id: outcome === 'closed' ? person : id(55), fee_id: fee, target, cleared: true } });
        });
        const started = page.waitForRequest(path);
        await body.getByRole('button', { name: 'Submit application', exact: true }).click();
        await started;
        if (outcome === 'closed') {
            await page.getByRole('button', { name: 'Close record', exact: true }).click();
            await expect(page.locator('#record-drawer')).toBeHidden();
            await page.locator('#directory-create').click();
        }
        const finished = page.waitForResponse(path);
        release();
        await (await finished).finished();
        if (outcome === 'closed') await expect(body.getByRole('combobox', { name: 'Person', exact: true })).toHaveValue('');
        else {
            await expect(body.getByText(/Private workflow details have been cleared/)).toBeFocused();
            await expect(body.locator('select')).toHaveCount(0);
            await expect(body).not.toContainText('Fictional Applicant');
        }
        await expect(body.locator('.application-intake')).toHaveCount(0);
        expect(attempts).toBe(1);
        expect(errors).toEqual([]);
    });
}
