const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

const id = suffix => `01K${String(suffix).padStart(23, '0')}`;
const program = id(1), term = id(2), person = id(3), student = id(4), section = id(5), account = id(6), requestId = id(7), formId = id(8);
const course = { id: section, term_id: term, course_code: 'MATH.101', course_number: '001A', title: 'Algebra', section_code: 'MATH.101.01', term_code: '26/FA', credits_milli: 3000, capacity: 25, enrolled: 8, fee_minor: 15000, currency: 'USD', web_registration: 1 };
const transcript = [{ student_id: student, id: id(65), grade_id: id(11), status: 'A', term_code: '26/FA',
    term_label_retained: 1, credit_type: 'institutional', course_code: 'MATH.101', course_title: 'Algebra', completed_milli: 3000, attempted_milli: 3000, grade_points_milli: 12000, grade_code: 'A', counts_gpa: true }];

const scoreDefaults = { bonus_hundredths: 0, excused: false, excluded: false, dropped: false };
const summaryDefaults = { graded: 1, excused: 0, excluded: 0, bonus_only: 0, bonus_pending: 0 };

test('student coursework explains protected assignments and the category cap', async ({ page }) => {
    await mockServices(page);
    await page.route('**/portal/api/students/*/sections/*/scores/', route => route.fulfill({ json: {
        student_id: student, section_id: section, enrollment_id: id(85),
        summary: { ...summaryDefaults, graded: 2, bonus_only: 1, mode: 'category', percent_hundredths: 10000, coverage_hundredths: 10000,
            pending: 0, excused: 0, excluded: 0, dropped: 0, bonus_enabled: true,
            categories: [{ title: 'Fictional coursework', percent_hundredths: 10000, raw_percent_hundredths: 17000,
                cap_at_hundred: true, capped: true, protected_assignments: 1, weight_hundredths: 10000,
                bonus_only_cap_hundredths: 500, bonus_only_raw_percent_hundredths: 2000,
                bonus_only_applied_percent_hundredths: 500, bonus_only_limited: true,
                regular_bonus_cap_hundredths: 250, regular_bonus_raw_percent_hundredths: 5000,
                regular_bonus_applied_percent_hundredths: 250, regular_bonus_limited: true,
                assignments: 2, graded: 2, coverage_hundredths: 10000 }] },
        items: [{ ...scoreDefaults, title: 'Fictional exam', earned_hundredths: 1500, possible_hundredths: 1000,
            bonus_hundredths: 500, category_title: 'Fictional coursework', category_weight_hundredths: 10000,
            drop_protected: true }, { ...scoreDefaults, title: 'Fictional optional bonus', earned_hundredths: 200, possible_hundredths: 0,
            bonus_hundredths: 200, category_title: 'Fictional coursework', category_weight_hundredths: 10000 }],
    } }));
    await page.goto('/portal/student/grades/');
    await page.getByRole('button', { name: 'MATH.101 · MATH.101.01: assignment scores', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('Category average capped at 100% before weighting.');
    await expect(dialog).toContainText('Uncapped category average: 170.00%.');
    await expect(dialog).toContainText('Bonus-only contribution limit: 5.00 percentage points.');
    await expect(dialog).toContainText('Recorded contribution: 20.00; counted before the category cap: 5.00 percentage points.');
    await expect(dialog).toContainText('Regular-assignment bonus contribution limit: 2.50 percentage points.');
    await expect(dialog).toContainText('Recorded contribution: 50.00; counted before the category cap: 2.50 percentage points.');
    await expect(dialog).toContainText('Protected from automatic drops');
    await expect(dialog).toContainText('Recorded bonus points are shown before category caps.');
    expect((await new AxeBuilder({ page }).include('#campus-dialog').analyze()).violations).toEqual([]);
});

for (const kind of ['bonus_only', 'regular_bonus']) {
for (const awaiting of [false, true]) test(`student coursework explains an explicit zero ${kind} limit${awaiting ? ' before regular grading' : ''}`, async ({ page }) => {
    await mockServices(page);
    await page.route('**/portal/api/students/*/sections/*/scores/', route => route.fulfill({ json: {
        student_id: student, section_id: section, enrollment_id: id(85),
        summary: { ...summaryDefaults, graded: awaiting ? 1 : 2, bonus_only: 1, mode: 'category', percent_hundredths: awaiting ? null : 9000, coverage_hundredths: awaiting ? 0 : 10000,
            pending: awaiting ? 1 : 0, excused: 0, excluded: 0, dropped: 0, bonus_enabled: true,
            categories: [{ title: 'Fictional coursework', percent_hundredths: awaiting ? null : 9000, weight_hundredths: 10000,
                [`${kind}_cap_hundredths`]: 0, [`${kind}_raw_percent_hundredths`]: awaiting ? null : 1000,
                [`${kind}_applied_percent_hundredths`]: awaiting ? null : 0, [`${kind}_limited`]: !awaiting,
                assignments: 2, graded: awaiting ? 1 : 2, coverage_hundredths: awaiting ? 0 : 10000 }] },
        items: [1000, 0].map(possible => ({ ...scoreDefaults, title: possible ? 'Regular work' : 'Optional work',
            category_title: 'Fictional coursework', category_weight_hundredths: 10000, possible_hundredths: possible,
            earned_hundredths: possible ? (awaiting ? null : 900) : 100, bonus_hundredths: possible ? 0 : 100 })),
    } }));
    await page.goto('/portal/student/grades/');
    await page.getByRole('button', { name: 'MATH.101 · MATH.101.01: assignment scores', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText(kind === 'bonus_only' ? 'Bonus-only contribution limit: 0.00 percentage points.'
        : 'Regular-assignment bonus contribution limit: 0.00 percentage points.');
    await expect(dialog).toContainText(awaiting ? 'Graded regular work is required before this contribution can be calculated.'
        : 'Recorded contribution: 10.00; counted before the category cap: 0.00 percentage points.');
    await expect(dialog.getByRole('spinbutton')).toHaveCount(0);
    expect((await new AxeBuilder({ page }).include('#campus-dialog').analyze()).violations).toEqual([]);
});
}

async function accessible(page) {
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => ({ id: item.id, nodes: item.nodes.map(node => ({ target: node.target, summary: node.failureSummary })) }))).toEqual([]);
}

for (const denied of [false, true]) test(`dated address comparison ${denied ? 'clears an unauthorized draft' : 'does not revive a removed address'}`, async ({ page }) => {
    await mockServices(page);
    const original = { id: id(77), purpose: 'home', lines: 'Fictional saved home', locality: '', region: '',
        postal_code: '00100', country_code: 'US', valid_from: '2026-08-01', valid_until: null };
    let refused = false, saves = 0;
    await page.route('**/portal/api/addresses/', route => {
        if (route.request().method() === 'POST') {
            refused = true; saves++;
            return route.fulfill({ status: 409, json: { error: 'Fictional current record changed.' } });
        }
        if (refused && denied) return route.fulfill({ status: 403, json: { error: 'Fictional private upstream error' } });
        return route.fulfill({ json: {
            person_id: person, addresses: refused ? [] : [original], new_ids: [id(78)], version: refused ? 2 : 1, mailing_managed: false,
            mailing_address: '', earlier_mailing_address: '', today: '2026-08-10',
            purposes: { home: 'Home', mailing: 'Mailing' }, countries: { US: 'United States' },
        } });
    });
    await page.goto('/portal/student/profile/');
    await page.getByRole('button', { name: 'Manage addresses', exact: true }).click();
    const address = page.getByLabel('Street or postal address', { exact: true });
    await address.fill('Fictional unsaved home edit');
    const save = page.getByRole('button', { name: 'Save addresses', exact: true });
    await save.click();
    await page.getByRole('button', { name: 'Compare saved addresses', exact: true }).press('Enter');
    if (denied) {
        await expect(page.getByText('Dated address details are not available for this account.', { exact: true })).toBeFocused();
        await expect(address).toHaveCount(0);
        await expect(page.getByText('Fictional private upstream error', { exact: true })).toHaveCount(0);
    } else {
        const conflicts = page.getByRole('list', { name: 'Addresses changed in both lists', exact: true });
        await expect(conflicts).toContainText('Entry removed');
        await expect(address).toHaveValue('Fictional unsaved home edit');
        await page.getByRole('button', { name: 'Keep only my non-conflicting edits', exact: true }).press('Enter');
        await expect(save).toBeFocused();
        await expect(address).toHaveCount(0);
    }
    expect(saves).toBe(1);
});

for (const mismatch of [false, true]) test(`contact conflict ${mismatch ? 'clears a mismatched private comparison' : 'uses the current managed mailing values without posting'}`, async ({ page }) => {
    await mockServices(page);
    let saves = 0;
    await page.route('**/portal/api/contact/', route => {
        saves++;
        return route.fulfill({ status: 409, json: { error: 'Contact information changed.' } });
    });
    await page.route(`**/portal/api/contact/${person}/`, route => route.fulfill({ json: {
        person_id: mismatch ? id(99) : person, contact: { preferred_name: 'Alex', phone: 'Fictional saved phone',
            address: 'Fictional managed mailing address', mailing_managed: true, version: 1 },
    } }));
    await page.goto('/portal/student/profile/');
    const address = page.getByLabel('Mailing address', { exact: true });
    await address.fill('Fictional unsaved mailing text');
    await page.getByRole('button', { name: 'Save personal information', exact: true }).click();
    await page.getByRole('button', { name: 'Compare saved contact information', exact: true }).press('Enter');
    if (mismatch) {
        await expect(page.getByText('Your contact details have been cleared because access could not be verified.')).toBeFocused();
        await expect(address).toHaveCount(0);
        await expect(page.getByText('Fictional managed mailing address', { exact: true })).toHaveCount(0);
    } else {
        await expect(address).toHaveValue('Fictional unsaved mailing text');
        await page.getByRole('button', { name: 'Use saved values', exact: true }).press('Enter');
        await expect(address).toHaveValue('Fictional managed mailing address');
        await expect(address).not.toBeEditable();
    }
    expect(saves).toBe(1);
});

async function mockServices(page, options = {}) {
    let emergency = { contacts: [], version: 0 };
    let rejectEmergency = options.rejectEmergency === true;
    const mutations = [];
    let registrationReviews = 0;
    const me = { person: { id: person, given_name: 'Alex', family_name: 'Example', institutional_id: 'S-EXAMPLE' },
        contact: { preferred_name: 'Alex', phone: '', address: '', version: 0 },
        students: [{ id: student, primary_program_id: program, entry_term_id: term, active: 1, enrollments: [{ id: id(85), section_id: section, term_id: term, section_code: course.section_code, course_code: course.course_code, title: 'Algebra', status: 'N', credits_milli: 3000 }] }],
        applications: [], restrictions: [], accounts: [{ id: account, student_id: student, term_id: term, currency: 'USD', balance_minor: options.balanceMinor ?? 15000 }],
        news: options.news || [{ title: 'A fictional campus update', content: 'A welcoming place to connect.' }],
        transcript_requests: [], request_id: requestId, payment_id: id(14) };
    await page.route(/\/(?:portal\/api|sis\/forms|sis\/registration-schedule)\//, async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.method() === 'POST' ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : null;
        if (data) { expect(req.headers()['x-csrf-token']).toBe('fictional-test-token'); mutations.push({ path, data }); }
        let result = {};
        if (path.startsWith('/portal/api/campus-news/')) {
            const articles = me.news.map((post, index) => ({
                ...post, id: id(100 - index), code: 'news-' + index, person_id: person,
                excerpt: post.excerpt || post.content, content_format: post.content_format || 'plain',
            }));
            result = path === '/portal/api/campus-news/' ? { person_id: person, next_after: null,
                items: articles.map(({ id, code, title, excerpt }) => ({ id, code, title, excerpt })) }
                : articles.find(post => path.endsWith('/' + post.code + '/'));
        } else if (path === '/portal/api/student-links/') result = { students: me.students.map(({ id }) => ({ id })) };
        else if (path === '/portal/api/grade-context/') {
            const context = options.me ? options.me(me) : me;
            result = { person_id: context.person.id, students: context.students, restrictions: context.restrictions };
        } else if (['/portal/api/me/', '/portal/api/profile-context/', '/portal/api/transcript-context/', '/portal/api/registration-context/'].includes(path)) result = options.me ? options.me(me) : me;
        else if (path === '/portal/api/accounts/context/') result = options.me ? options.me(me) : me;
        else if (path.endsWith('/degree-programs/')) {
            if (options.pursuitsDenied) return route.fulfill({ status: 403, json: { error: 'Fictional unavailable pursuits.' } });
            result = { student_id: path.split('/')[4], after: data.after, items: options.pursuits || [{ id: id(17), program_code: 'BS.CS',
                program_title: 'Computer Science', term_code: '26/FA', status: 'active' }], next_after: null };
        }
        else if (path === '/sis/registration-schedule/review/') result = { status: 'not_rechecked', mode: 'block', blocked: false, conflict_count: 0, unpublished_count: 0, conflicts: [] };
        else if (path === '/portal/api/applications/') result = { person_id: person, items: me.applications };
        else if (path === '/portal/api/programs/') result = { items: [{ id: program, code: 'BS.CS', title: 'Computer Science', form_id: formId }], next_after: null };
        else if (path === '/portal/api/courses/') result = { items: [course], next_after: null };
        else if (path === '/portal/api/registration/review/') {
            if (options.oldReviewGate && data.assignment_id === id(17)) {
                await options.oldReviewGate;
                return route.fulfill({ status: 403, json: { error: 'Fictional old review denial.' } });
            }
            registrationReviews++;
            result = {
            operation_id: options.freshRegistrationProof ? id(30 + registrationReviews) : id(16),
            revision: 'a'.repeat(64), review_token: 'fictional-registration-review',
            section: { id: section, code: course.section_code, course_code: course.course_code,
                course_title: course.title, credits_milli: 3000, active: true, seats_remaining: 17,
                prerequisite_courses: [] },
            students: [{ id: student, assignment_id: data.assignment_id, issues: [], readiness: [], enrollment_id: null,
                prerequisites: { status: 'not_required', course_statuses: [], missing_count: 0 },
                schedule: { status: 'clear', blocked: false, conflict_count: 0, unpublished_count: 0, conflicts: [] },
                charges: { currency: 'USD', total_minor: 15000, items: [], problems: [] } }],
            };
        }
        else if (path === '/portal/api/register/') result = { batch_id: data.operation_id, section_id: section, created: 1,
            existing: 0, registrations: [{ student_id: student, enrollment_id: id(19), created: true, status: 'N' }] };
        else if (path.includes('/transcript/')) result = { items: transcript };
        else if (path.includes('/scores/')) result = {
            student_id: student, section_id: section, enrollment_id: id(85),
            summary: { ...summaryDefaults, mode: 'points', percent_hundredths: 9500, coverage_hundredths: 10000,
                pending: 0, excused: 0, excluded: 0, dropped: 0 },
            items: [{ ...scoreDefaults, title: 'Fictional problem set', earned_hundredths: 9500, possible_hundredths: 10000 }],
        };
        else if (path === '/portal/api/emergency-contacts/') {
            if (data && rejectEmergency) {
                rejectEmergency = false;
                return route.fulfill({ status: 409, json: { error: 'This record changed. Reload it before trying again.' } });
            }
            if (data) emergency = { contacts: data.contacts, version: emergency.version + 1 };
            result = data ? { status: 'saved' } : { person_id: person, ...emergency };
        }
        else if (path === '/portal/api/contact/' + person + '/') result = { person_id: person,
            contact: { mailing_managed: false, ...me.contact } };
        else if (path === '/portal/api/contact/') { me.contact = { ...data, version: 1 }; result = { status: 'saved' }; }
        else if (path === '/portal/api/service-fees/page/') result = {
            person_id: person, purpose: data.purpose, after: null, next_after: null, items: [],
        };
        else if (path === '/portal/api/service-fees/prepare/') result = { required: false, fee_id: null, cleared: true };
        else if (path === '/portal/api/transcripts/') { me.transcript_requests = [{ id: requestId, student_id: student, delivery: data.delivery, status: 'pending', requested_at: '2026-11-06T12:00:00Z', version: 0 }]; result = { id: requestId }; }
        else if (path.endsWith('/status/') && path.includes('/transcripts/')) { me.transcript_requests[0].status = data.status; me.transcript_requests[0].version++; result = { status: 'changed' }; }
        else if (path === '/portal/api/payments/status/') result = { enabled: false };
        else if (path === `/portal/api/accounts/${account}/`) result = { id: account, currency: 'USD', balance_minor: 15000, entries: [{ type: 'charge', minor: 15000, currency: 'USD', reversed: false }] };
        else if (path === '/portal/api/tuition/bills/') result = { items: [], next_after: null };
        else if (path === `/sis/forms/programs/${program}/active/`) result = { id: formId, name: 'Fictional computing application', application_program_id: program, submission_id: id(15), fields: [
            { key: 'transfer', label: 'Transfer applicant?', type: 'checkbox', required: false },
            { key: 'college', label: 'Previous college', type: 'text', required: true, show_when: { condition: 'AND', rules: [{ id: 'transfer', operator: 'equal', value: true }] } },
        ] };
        else if (path === `/sis/forms/${formId}/submissions/`) result = { id: id(16), submission_id: id(15), status: 'submitted' };
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    return mutations;
}

test('a late denied review for the earlier pursuit cannot replace the currently reviewed selection', async ({ page }) => {
    let release;
    const oldReviewGate = new Promise(resolve => { release = resolve; });
    const mutations = await mockServices(page, { oldReviewGate, pursuits: [
        { id: id(17), program_code: 'FIRST', program_title: 'Fictional first program', term_code: '26/FA', status: 'active' },
        { id: id(18), program_code: 'SECOND', program_title: 'Fictional second program', term_code: '26/FA', status: 'active' },
    ] });
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    const choice = page.getByLabel('Program pursuit for this registration', { exact: true });
    const accept = page.getByRole('button', { name: 'Confirm registration', exact: true });
    await expect(accept).toBeDisabled();
    await choice.selectOption(id(17));
    await expect.poll(() => mutations.some(call => call.path.endsWith('/registration/review/'))).toBe(true);
    await choice.selectOption(id(18));
    await expect(accept).toBeEnabled();
    const response = page.waitForResponse(reply => reply.status() === 403 && new URL(reply.url()).pathname.endsWith('/registration/review/'));
    release(); await response;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(choice).toHaveValue(id(18));
    await expect(accept).toBeEnabled();
    await expect(page.locator('#campus-error')).toBeHidden();
    await accept.click();
    await expect(page.getByRole('dialog')).toBeHidden();
    expect(mutations.find(call => call.path === '/portal/api/register/').data.assignment_id).toBe(id(18));
});

test('denied initial pursuit choices clear the private registration workspace before confirmation', async ({ page }) => {
    const mutations = await mockServices(page, { pursuitsDenied: true });
    await page.goto('/portal/student/registration/');
    await expect(page.getByRole('alert').filter({ hasText: 'Private registration details and your schedule draft have been cleared' })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Review & register', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Review schedule', exact: true })).toHaveCount(0);
    expect(mutations.some(item => item.path.endsWith('/register/'))).toBe(false);
});

test('a Grades return selects the exact attempt without substituting another attempt for the same course', async ({ page }) => {
    await mockServices(page);
    const items = [{ ...transcript[0], id: id(65), grade_code: 'B' }, { ...transcript[0], id: id(66), grade_code: 'A', term_code: '27/SP', term_label_retained: '0' }];
    let detailReads = 0;
    await page.route('**/academic-records/**', route => { detailReads++; return route.abort(); });
    await page.route('**/transcript/', route => route.fulfill({ json: { items } }));
    await page.goto(`/portal/student/grades/#credit-${id(65)}`);
    const table = page.getByRole('table', { name: 'Your unofficial academic record', exact: true });
    const target = table.getByRole('row').filter({ has: page.getByRole('cell', { name: 'B', exact: true }) });
    await expect(target.getByRole('link', { name: /26\/FA · B · Record row 1/ })).toBeFocused();
    await expect(table.getByRole('link', { name: /27\/SP · Current label · A · Record row 2/ }))
        .toHaveAttribute('href', '/portal/student/grades/records/' + id(66) + '/');
    await expect(page).toHaveURL(/\/portal\/student\/grades\/$/);
    await page.goto(`/portal/student/grades/#credit-${id(67)}`);
    await page.reload();
    const missing = page.getByRole('status').filter({ hasText: 'That academic attempt is not listed in your current record.' });
    await expect(missing).toBeFocused();
    await expect(table.getByRole('row')).toHaveCount(3);
    expect(detailReads).toBe(0);
});

for (const problem of ['different student', 'duplicate credit']) {
    test('grade reader clears the list on a ' + problem, async ({ page }) => {
        await mockServices(page);
        const extra = { ...transcript[0], course_title: 'Fictional private attempt' };
        if (problem === 'different student') Object.assign(extra, { student_id: id(67), id: id(66) });
        await page.route('**/transcript/', route => route.fulfill({ json: { items: [...transcript, extra] } }));
        await page.goto('/portal/student/grades/');
        await expect(page.getByRole('alert').filter({ hasText: 'Private grade and coursework details' })).toBeVisible();
        await expect(page.locator('#campus-main')).not.toContainText('Fictional private attempt');
        await expect(page.getByRole('link', { name: /View current grade details/ })).toHaveCount(0);
    });
}

test('an unrecognized enrollment return hint never starts a status read', async ({ page }) => {
    await mockServices(page, { me: data => {
        data.students[0].enrollments[0].id = id(19);
        return data;
    } });
    let outcomes = 0;
    await page.route('**/enrollment-outcomes/**', route => { outcomes++; return route.abort(); });
    await page.goto(`/portal/student/registration/#enrollment-${id(90)}`);
    await expect(page.getByRole('status').filter({ hasText: 'That enrollment is not in your current registration list.' })).toBeFocused();
    await expect(page.getByRole('button', { name: /^View enrollment status for / })).not.toBeFocused();
    await expect(page).toHaveURL(/\/portal\/student\/registration\/$/);
    expect(outcomes).toBe(0);
});

test('an enrollment return waits for an authorized registration overview after a temporary error', async ({ page }) => {
    await mockServices(page, { me: data => {
        data.students[0].enrollments[0].id = id(19);
        return data;
    } });
    await page.route('**/portal/api/registration-context/', route => route.fulfill({ status: 409, json: { error: 'Fictional overview issue.' } }), { times: 1 });
    await page.goto(`/portal/student/registration/#enrollment-${id(19)}`);
    const retry = page.getByRole('button', { name: 'Retry registration overview', exact: true });
    await expect(retry).toBeVisible();
    await expect(page.getByRole('button', { name: /^View enrollment status for / })).toHaveCount(0);
    await retry.press('Enter');
    await expect(page.getByRole('button', { name: /^View enrollment status for / })).toBeFocused();
    await expect(page).toHaveURL(/\/portal\/student\/registration\/$/);
});

test('an enrollment return focuses the exact listed attempt even when the row has no status action', async ({ page }) => {
    await mockServices(page, { me: data => {
        Object.assign(data.students[0].enrollments[0], { id: id(19), status: 'D' });
        return data;
    } });
    await page.goto(`/portal/student/registration/#enrollment-${id(19)}`);
    const row = page.getByRole('table', { name: 'Your course registrations' }).getByRole('row').filter({ hasText: 'Dropped' });
    await expect(row.getByText(course.course_code, { exact: true })).toBeFocused();
    await expect(page).toHaveURL(/\/portal\/student\/registration\/$/);
});

test('a definite single-registration refusal requires a fresh review', async ({ page }) => {
    const mutations = await mockServices(page, { freshRegistrationProof: true });
    await page.route('**/portal/api/register/', route => route.fulfill({ status: 409, json: { error: 'Fictional stale review.' } }), { times: 1 });
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    const dialog = page.getByRole('dialog');
    const confirm = dialog.getByRole('button', { name: 'Confirm registration', exact: true });
    const reference = dialog.getByRole('region', { name: 'Registration reference' });
    await expect(reference.locator('code')).toHaveText(id(31));
    await confirm.click();
    await expect(dialog.getByRole('alert').filter({ hasText: 'This review is no longer current.' })).toBeFocused();
    await expect(confirm).toBeDisabled();
    await expect(reference).toHaveCount(0);
    await expect(dialog.getByRole('button', { name: 'Retry original request', exact: true })).toHaveCount(0);
    const refresh = dialog.getByRole('button', { name: 'Refresh review', exact: true });
    await refresh.press('Enter');
    await expect(confirm).toBeEnabled();
    await expect(reference.locator('code')).toHaveText(id(32));
    await confirm.press('Enter');
    await expect(dialog).toBeHidden();
    const reviews = mutations.filter(call => call.path === '/portal/api/registration/review/');
    expect(reviews).toHaveLength(2);
    expect(mutations.find(call => call.path === '/portal/api/register/').data.operation_id).toBe(id(32));
});

for (const outcome of ['mismatched section', 'revoked access']) {
    test(`checking an uncertain registration clears private details on ${outcome}`, async ({ page }) => {
        await mockServices(page);
        await page.route('**/portal/api/register/', route => route.abort('failed'));
        await page.route('**/registration-receipts/**', route => {
            expect(route.request().method()).toBe('GET');
            expect(route.request().postData()).toBeNull();
            expect(new URL(route.request().url()).search).toBe('');
            if (outcome === 'revoked access') return route.fulfill({ status: 403, json: {} });
            return route.fulfill({ json: { batch_id: id(16), section_id: id(90), created: 1, existing: 0,
                registrations: [{ student_id: student, enrollment_id: id(91), created: true, status: 'A' }] } });
        });
        await page.goto('/portal/student/registration/');
        await page.getByRole('button', { name: 'Review & register', exact: true }).click();
        const dialog = page.getByRole('dialog');
        await dialog.getByRole('button', { name: 'Confirm registration', exact: true }).click();
        await dialog.getByRole('button', { name: 'Check saved registration', exact: true }).click();
        await expect(dialog.getByRole('alert').filter({ hasText: /Private registration details.*cleared/ })).toBeFocused();
        await expect(dialog.getByRole('region', { name: 'Registration reference' })).toHaveCount(0);
        await expect(dialog.getByRole('button', { name: 'Retry original request', exact: true })).toHaveCount(0);
    });
}

test('three academic themes, public news and course discovery are responsive and accessible', async ({ page }) => {
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    await mockServices(page);
    for (const theme of ['campus-harbor', 'campus-quad', 'campus-horizon']) {
        const response = await page.goto(`/portal/?theme=${theme}&guest=1`);
        expect(response.headers()['cache-control']).toContain('no-store');
        await expect(page.getByRole('heading', { level: 1 })).toContainText('curiosity');
        await expect(page.locator('.campus-hero-art img')).toBeVisible();
        await accessible(page);
        await page.screenshot({ path: `test-results/${theme}-desktop.png`, fullPage: true });
    }
    await page.goto('/portal/courses/?guest=1');
    await expect(page.locator('#campus-course-results')).toContainText('MATH.101');
    await expect(page.locator('#campus-course-results')).toContainText('Course number 001A');
    await page.getByLabel('Academic term').selectOption(term);
    await page.getByLabel('Course code, title, or section').fill('MATH.101');
    await page.getByRole('button', { name: 'Find courses' }).click();
    await expect(page.locator('#campus-course-count')).toContainText('1');
    await accessible(page);
    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto('/portal/?guest=1');
    await page.getByRole('button', { name: 'Open navigation' }).click();
    await expect(page.getByRole('link', { name: 'Login', exact: true })).toBeVisible();
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.screenshot({ path: 'test-results/campus-mobile.png', fullPage: true });
    expect(errors).toEqual([]);
});

test('student applications, records, registration and accounts stay in one accessible portal', async ({ page }) => {
    const mutations = await mockServices(page);
    const errors = []; page.on('pageerror', error => errors.push(error.stack));
    await page.goto('/portal/student/');
    await expect(page.locator('#campus-service-content')).toContainText('Alex');
    await accessible(page);
    await page.screenshot({ path: 'test-results/campus-student-desktop.png', fullPage: true });
    await page.goto('/portal/student/profile/');
    await page.getByLabel('What would you like us to call you?').fill('Avery');
    await page.getByRole('button', { name: 'Save personal information' }).click();
    await expect(page.locator('#campus-notice')).toContainText('up to date');
    expect(mutations.at(-1).data.version).toBe(0);
    await accessible(page);
    await page.goto('/portal/apply/');
    await page.getByText('Search all academic programs', { exact: true }).click();
    await page.getByLabel('Program code or title').fill('BS.CS');
    await page.getByRole('button', { name: 'Find programs' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'matching programs loaded' })).toContainText('1');
    await page.getByLabel('Choose your academic program').selectOption(program);
    await page.getByLabel('When would you like to begin?').selectOption(term);
    await page.getByRole('button', { name: 'Continue to your application' }).click();
    await expect(page.getByLabel('Previous college')).toBeHidden();
    await page.getByLabel('Transfer applicant?').check();
    await page.getByLabel('Previous college').fill('Fictional College');
    await accessible(page);
    await page.getByRole('button', { name: 'Review answers' }).click();
    await expect(page.locator('.application-answer-review')).toContainText('Fictional College');
    await page.getByRole('button', { name: 'Submit application' }).click();
    await expect(page.locator('#campus-service-content')).toContainText('one step closer');
    expect(mutations.at(-1).data.answers).toEqual({ transfer: true, college: 'Fictional College' });
    await page.goto('/portal/student/grades/');
    await expect(page.getByRole('link', { name: 'Review degree progress', exact: true })).toHaveAttribute('href', '/portal/student/progress/');
    await expect(page.locator('#campus-service-content')).not.toContainText('4.000');
    await page.getByRole('button', { name: /assignment scores/ }).click();
    await expect(page.locator('#campus-dialog')).toContainText('95');
    await accessible(page);
    await page.getByRole('button', { name: 'Close details' }).click();
    await expect(page.getByRole('button', { name: /assignment scores/ })).toBeFocused();
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Review & register' }).click();
    await accessible(page);
    await page.getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(page.locator('[data-enrollment-receipt]')).toContainText('registered');
    expect(mutations.find(call => call.path === '/portal/api/register/').data).toEqual({ student_id: student, section_id: section,
        assignment_id: id(17),
        basis: 'standard', credits_milli: null,
        operation_id: id(16), revision: 'a'.repeat(64), review_token: 'fictional-registration-review' });
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: 'Request official transcript' }).click();
    await expect(page.locator('#campus-service-content')).toContainText('pending');
    await page.getByRole('button', { name: 'Cancel request', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm cancellation', exact: true }).click();
    await expect(page.locator('#campus-service-content')).toContainText('cancelled');
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'View statement' }).click();
    await expect(page.locator('#campus-dialog')).toContainText('$150.00');
    await accessible(page);
    await page.getByRole('button', { name: 'Close details' }).click();
    await page.getByRole('button', { name: 'Pay bill', exact: true }).click();
    await expect(page.locator('#campus-dialog')).toContainText('not yet available');
    await page.getByRole('button', { name: 'Close details' }).click();
    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto('/portal/student/');
    await expect(page.locator('#campus-service-content')).toContainText('Alex');
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.screenshot({ path: 'test-results/campus-student-mobile.png', fullPage: true });
    expect(errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    await page.evaluate(() => dispatchEvent(new PageTransitionEvent('pagehide')));
    await expect(page.locator('#campus-service-content')).toContainText('Sign in');
    await expect(page.locator('#campus-main')).not.toContainText('Alex');
    await expect(page.locator('#campus-dialog-body')).toBeEmpty();
});

test('campus sign-in and account creation have accessible labels and keyboard focus', async ({ page }) => {
    await page.goto('/login/?guest=1');
    await expect(page.getByLabel('Email address')).toBeVisible();
    await page.keyboard.press('Tab');
    await expect(page.locator('.campus-skip')).toBeFocused();
    await accessible(page);
    await page.goto('/register/?guest=1');
    await expect(page.getByLabel('Password', { exact: true })).toHaveAttribute('autocomplete', 'new-password');
    await accessible(page);
});

for (const theme of ['campus-harbor', 'campus-quad', 'campus-horizon']) test(`${theme} offers email Login and prospect Apply with no public username or signup control`, async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    for (const [path, heading, autocomplete] of [['/login/', 'Login', 'current-password'], ['/register/', 'Apply', 'new-password']]) {
        await page.goto(`${path}?guest=1&theme=${theme}`);
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await expect(page.getByRole('heading', { name: heading, exact: true })).toBeVisible();
        await expect(page.getByLabel('Email address', { exact: true })).toHaveAttribute('type', 'email');
        await expect(page.getByLabel('Password', { exact: true })).toHaveAttribute('autocomplete', autocomplete);
        await expect(page.locator('input[name="username"]')).toHaveCount(0);
        await expect(page.getByRole('main')).not.toContainText(/sign\s*up|create (?:your |a )?(?:campus )?account/i);
        if (path === '/register/') {
            await expect(page.getByLabel('Given name', { exact: true })).toBeVisible();
            await expect(page.getByLabel('Family name', { exact: true })).toBeVisible();
            await expect(page.getByRole('main')).toContainText('Staff accounts must be created by an administrator');
        }
        await accessible(page);
        await page.getByLabel('Email address', { exact: true }).focus();
        await page.keyboard.press('Tab');
        await expect(path === '/register/' ? page.getByLabel('Given name', { exact: true })
            : page.getByLabel('Password', { exact: true })).toBeFocused();
    }
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('published course descriptions remain keyboard accessible plain text on narrow screens', async ({ page }) => {
    const description = 'Fictional first paragraph.\n<script>window.fictionalPortalDescriptionExecuted = true</script>\nSecond paragraph.';
    course.description = description;
    try {
        await mockServices(page);
        await page.setViewportSize({ width: 375, height: 812 });
        await page.goto('/portal/courses/?guest=1');
        const disclosure = page.locator('#campus-course-results summary').filter({ hasText: 'Course description' });
        await disclosure.focus();
        await page.keyboard.press('Enter');
        await expect(page.locator('#campus-course-results .campus-course-description')).toHaveText(description);
        expect(await page.evaluate(() => window.fictionalPortalDescriptionExecuted)).toBeUndefined();
        await accessible(page);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    } finally {
        delete course.description;
    }
});


test('failed campus sign-in shows a generic accessible notice without retaining credentials', async ({ page }) => {
    await page.goto('/login/?guest=1&notice=credentials');
    await expect(page.getByRole('alert')).toContainText('Check your email address and password');
    await expect(page.getByLabel('Email address')).toBeFocused();
    await expect(page.getByLabel('Email address')).toHaveAttribute('aria-invalid', 'true');
    await expect(page.getByLabel('Password', { exact: true })).toHaveValue('');
    await accessible(page);
    await page.setViewportSize({ width: 375, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});


test('owners order and clear emergency contacts using the shared accessible editor without losing rejected values', async ({ page }) => {
    const mutations = await mockServices(page, { rejectEmergency: true });
    await page.goto('/portal/student/profile/');
    await page.getByRole('button', { name: 'Manage emergency contacts', exact: true }).click();
    await page.getByRole('button', { name: 'Add emergency contact', exact: true }).click();
    let card = page.locator('[data-emergency-list] fieldset').first();
    await card.getByLabel('Name', { exact: true }).fill('Fictional Relative');
    await card.getByLabel('Phone number', { exact: true }).fill('001234');
    await page.getByRole('button', { name: 'Add emergency contact', exact: true }).click();
    card = page.locator('[data-emergency-list] fieldset').nth(1);
    await card.getByLabel('Name', { exact: true }).fill('Fictional Friend');
    await card.getByLabel('Phone number', { exact: true }).fill('005678');
    await page.getByRole('button', { name: 'Move earlier: contact 2', exact: true }).press('Enter');
    await expect(page.locator('[data-emergency-list] fieldset').first().getByLabel('Name', { exact: true })).toHaveValue('Fictional Friend');
    await page.getByRole('button', { name: 'Save emergency contacts', exact: true }).click();
    await expect(page.locator('#campus-service-content').getByRole('alert').filter({ hasText: 'This record changed' })).toBeVisible();
    await expect(page.locator('[data-emergency-list] fieldset').first().getByLabel('Phone number', { exact: true })).toHaveValue('005678');
    await expect(page.getByRole('button', { name: 'Save emergency contacts', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Compare saved emergency contacts', exact: true }).press('Enter');
    await expect(page.getByText('The saved list has no emergency contacts.', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Keep my draft list', exact: true }).press('Enter');
    await expect(page.getByRole('button', { name: 'Save emergency contacts', exact: true })).toBeFocused();
    await page.getByRole('button', { name: 'Save emergency contacts', exact: true }).click();
    await expect.poll(() => mutations.filter(item => item.path === '/portal/api/emergency-contacts/').length).toBe(2);
    await expect(page.getByRole('button', { name: 'Save emergency contacts', exact: true })).toBeEnabled();
    const sent = mutations.filter(item => item.path === '/portal/api/emergency-contacts/')[1];
    expect(sent.data.contacts.map(item => item.name)).toEqual(['Fictional Friend', 'Fictional Relative']);
    expect(sent.data.contacts[1].phone).toBe('001234');
    await accessible(page);
    await page.getByRole('button', { name: 'Remove contact 1', exact: true }).click();
    await page.getByRole('button', { name: 'Remove contact 1', exact: true }).click();
    await page.getByRole('button', { name: 'Save emergency contacts', exact: true }).click();
    await expect.poll(() => mutations.filter(item => item.path === '/portal/api/emergency-contacts/').length).toBe(3);
    expect(mutations.filter(item => item.path === '/portal/api/emergency-contacts/')[2].data).toEqual({ contacts: [], version: 1, person_id: person });
    await page.setViewportSize({ width: 375, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await accessible(page);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

for (const denied of [false, true]) test(`emergency contact comparison ${denied ? 'clears the draft on access loss' : 'adopts the saved list without posting'}`, async ({ page }) => {
    const mutations = await mockServices(page, { rejectEmergency: true });
    await page.goto('/portal/student/profile/');
    await page.getByRole('button', { name: 'Manage emergency contacts', exact: true }).click();
    await page.getByRole('button', { name: 'Add emergency contact', exact: true }).click();
    const contact = page.locator('[data-emergency-list] fieldset');
    await contact.getByLabel('Name', { exact: true }).fill('Fictional private draft contact');
    await contact.getByLabel('Phone number', { exact: true }).fill('0055501100');
    await page.getByRole('button', { name: 'Save emergency contacts', exact: true }).click();
    await page.route('**/portal/api/emergency-contacts/', route => denied
        ? route.fulfill({ status: 403, json: { error: 'Fictional private upstream refusal' } })
        : route.fulfill({ json: { person_id: person, version: 1,
            contacts: [{ name: 'Fictional saved contact', phone: '00055501200', relationship: '', email: '' }] } }));
    await page.getByRole('button', { name: 'Compare saved emergency contacts', exact: true }).press('Enter');
    if (denied) {
        await expect(page.getByText('Emergency contact details are not available for this account.', { exact: true })).toBeFocused();
        await expect(contact).toHaveCount(0);
        await expect(page.getByText('Fictional private upstream refusal', { exact: true })).toHaveCount(0);
    } else {
        await page.getByRole('button', { name: 'Use the saved list', exact: true }).press('Enter');
        await expect(contact.getByLabel('Name', { exact: true })).toHaveValue('Fictional saved contact');
        await expect(contact.getByLabel('Phone number', { exact: true })).toHaveValue('00055501200');
    }
    expect(mutations.filter(item => item.path === '/portal/api/emergency-contacts/')).toHaveLength(1);
});

for (const theme of ['campus-harbor', 'campus-quad', 'campus-horizon'])
for (const balanceMinor of [-10000, 0, 2500]) test(`student account ${balanceMinor} distinguishes credit from an issued refund${theme === 'campus-harbor' ? '' : ` in ${theme}`}`, async ({ page }) => {
    await mockServices(page, { balanceMinor });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route(`**/portal/api/accounts/${account}/`, route => route.fulfill({
        json: { id: account, currency: 'USD', balance_minor: balanceMinor, entries: [] },
        headers: { 'Cache-Control': 'private, no-store' },
    }));
    await page.goto(`/portal/student/accounts/?theme=${theme}`);
    const explanation = 'This credit remains on your student account. It does not mean a cash refund has been issued. Contact student accounts to review refund options.';
    const card = page.locator('.campus-surface').filter({ has: page.getByRole('button', { name: 'View statement', exact: true }) });
    await expect(card.getByText(explanation, { exact: true })).toHaveCount(balanceMinor < 0 ? 1 : 0);
    await expect(card).toContainText(balanceMinor < 0 ? 'Credit balance' : balanceMinor > 0 ? 'Amount due' : 'Current balance');
    await expect(page.getByRole('button', { name: 'Pay bill', exact: true })).toHaveCount(balanceMinor > 0 ? 1 : 0);
    await page.getByRole('button', { name: 'View statement', exact: true }).focus();
    await page.keyboard.press('Enter');
    const dialog = page.locator('#campus-dialog');
    await expect(dialog).toBeVisible();
    await expect(dialog.getByText(explanation, { exact: true })).toHaveCount(balanceMinor < 0 ? 1 : 0);
    await page.setViewportSize({ width: 320, height: 812 });
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await accessible(page);
    expect(await dialog.evaluate(node => node.scrollWidth <= node.clientWidth)).toBe(true);
    if (balanceMinor < 0 && theme === 'campus-harbor') await page.screenshot({ path: '/tmp/etsis-student-credit-statement-mobile.png', fullPage: true });
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(page.getByRole('button', { name: 'View statement', exact: true })).toBeFocused();
    await expect(card.getByText(explanation, { exact: true })).toHaveCount(balanceMinor < 0 ? 1 : 0);
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    const skip = await page.locator('.campus-skip').evaluate(node => ({
        focused: node.matches(':focus'), bottom: node.getBoundingClientRect().bottom,
    }));
    expect(skip).toEqual({ focused: false, bottom: 0 });
    if (balanceMinor < 0 && theme === 'campus-harbor') await page.screenshot({ path: '/tmp/etsis-student-credit-account-mobile.png', fullPage: true });
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});

test('students see linked charge credits as deductions in their own statement', async ({ page }) => {
    await mockServices(page);
    await page.route(`**/portal/api/accounts/${account}/`, route => route.fulfill({
        json: { id: account, currency: 'USD', balance_minor: 12500, entries: [
            { type: 'charge', minor: 15000, currency: 'USD', reversed: false },
            { type: 'charge_credit', minor: 2500, currency: 'USD', reversed: false },
        ] }, headers: { 'Cache-Control': 'private, no-store' },
    }));
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'View statement' }).click();
    const dialog = page.locator('#campus-dialog');
    await expect(dialog).toContainText('charge credit');
    await expect(dialog).toContainText('-$25.00');
    await expect(dialog).toContainText('$125.00');
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
});

test('student statements identify a refund payment link without receipt details or reasons', async ({ page }) => {
    await mockServices(page);
    await page.route(`**/portal/api/accounts/${account}/`, route => route.fulfill({
        json: { id: account, currency: 'USD', balance_minor: -13000, entries: [
            { operation_id: id(71), type: 'payment', minor: 10000, currency: 'USD', reversed: false },
            { operation_id: id(73), type: 'payment', minor: 5000, currency: 'USD', reversed: false },
            { operation_id: id(72), type: 'refund', minor: 2000, currency: 'USD', reversed: false,
                refund_allocations: [{ payment_operation_id: id(71), amount_minor: 1250 },
                    { payment_operation_id: id(73), amount_minor: 750 }] },
        ] }, headers: { 'Cache-Control': 'private, no-store' },
    }));
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'View statement' }).click();
    await expect(page.locator('#campus-dialog')).toContainText(`For payment ${id(71).slice(-8)}`);
    await expect(page.locator('#campus-dialog')).toContainText('-$130.00');
    await expect(page.locator('#campus-dialog')).toContainText(`For payment ${id(73).slice(-8)} · $7.50`);
    await expect(page.locator('#campus-dialog').getByRole('row')).toHaveCount(4);
    await accessible(page);
});

test('an account statement does not guess at a missing or ambiguous refund payment', async ({ page }) => {
    await mockServices(page);
    const payment = { operation_id: id(71), type: 'payment', minor: 5000, currency: 'USD', reversed: true };
    await page.route(`**/portal/api/accounts/${account}/`, route => route.fulfill({
        json: { id: account, currency: 'USD', balance_minor: 0, entries: [
            payment, { ...payment, minor: 7000 },
            { operation_id: id(72), type: 'refund', minor: 2500, currency: 'USD', reversed: true,
                refund_allocations: [{ payment_operation_id: id(71), amount_minor: 1000 },
                    { payment_operation_id: id(73), amount_minor: 1500 }] },
        ] }, headers: { 'Cache-Control': 'private, no-store' },
    }));
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'View statement', exact: true }).click();
    const dialog = page.locator('#campus-dialog');
    await expect(dialog.getByText(/The original payment cannot be matched/)).toHaveCount(2);
    await expect(dialog.getByRole('button', { name: /^For payment/ })).toHaveCount(0);
    await expect(dialog.getByText('Reversed', { exact: true })).toHaveCount(3);
});

for (const fault of ['wrong total', 'duplicate payment', 'zero share']) {
    test(`a malformed refund allocation with ${fault} cannot open an owner statement`, async ({ page }) => {
        await mockServices(page);
        const payment = { operation_id: id(71), type: 'payment', minor: 5000, currency: 'USD', reversed: false };
        const links = [{ payment_operation_id: id(71), amount_minor: fault === 'zero share' ? 0 : 500 },
            { payment_operation_id: fault === 'duplicate payment' ? id(71) : id(73), amount_minor: fault === 'zero share' ? 1000 : 500 }];
        await page.route(`**/portal/api/accounts/${account}/`, route => route.fulfill({ json: {
            id: account, currency: 'USD', balance_minor: -11000, entries: [payment,
                { ...payment, operation_id: id(73), minor: 7000 },
                { operation_id: id(72), type: 'refund', minor: fault === 'wrong total' ? 2000 : 1000,
                    currency: 'USD', reversed: false, refund_allocations: links }],
        } }));
        await page.goto('/portal/student/accounts/');
        await page.getByRole('button', { name: 'View statement' }).click();
        const dialog = page.locator('#campus-dialog');
        await expect(dialog.getByRole('alert')).toBeFocused();
        await expect(dialog.getByRole('table')).toHaveCount(0);
        await expect(dialog).not.toContainText('-$110.00');
    });
}


test('student statements explain the retained registration credits and rate', async ({ page }) => {
    await mockServices(page);
    await page.route(`**/portal/api/accounts/${account}/`, route => route.fulfill({
        json: { id: account, currency: 'USD', balance_minor: 152, entries: [
            { operation_id: id(71), type: 'charge', minor: 152, currency: 'USD', reversed: false,
                charge_source: 'credit_tuition', charge_source_label: 'Per-credit tuition',
                registration_price: { enrollment_id: id(73), rule_id: id(74), name: 'Fictional tuition',
                    credits_milli: 1500, rate_minor: 101, currency: 'USD', rounding: 'half_up' } },
        ] }, headers: { 'Cache-Control': 'private, no-store' },
    }));
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'View statement' }).click();
    await expect(page.locator('#campus-dialog')).toContainText('Fictional tuition');
    await expect(page.locator('#campus-dialog')).toContainText('1.5 credits × $1.01 per credit');
    await expect(page.locator('#campus-dialog')).toContainText('Per-credit tuition');
    await expect(page.locator('#campus-dialog')).toContainText('$1.52');
    await accessible(page);
});


test('campus updates render rich text while removing unsafe elements and keeping plain text literal', async ({ page }) => {
    await mockServices(page, { news: [
        { title: 'Fictional rich campus news', content_format: 'html', content: '<p>Rich news</p>',
            excerpt: 'Fictional campus welcome.', content_html: '<p>Fictional <strong>campus welcome</strong>.</p><img src=x onerror="window.newsAttack=1"><script>window.newsAttack=1</script>' },
        { title: 'Fictional literal news', content_format: 'plain', content: '<b>Literal wording</b>', content_html: null },
    ] });
    await page.goto('/portal/student/updates/');
    await expect(page.getByText('<b>Literal wording</b>', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Read update', exact: true }).first().click();
    await expect(page.locator('.campus-article-body strong')).toHaveText('campus welcome');
    await expect(page.locator('.campus-article-body img, .campus-article-body script, .campus-article-body b')).toHaveCount(0);
    expect(await page.evaluate(() => window.newsAttack)).toBeUndefined();
    await page.setViewportSize({ width: 375, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await accessible(page);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

const gradeButton = page => page.getByRole('button', { name: 'MATH.101 · MATH.101.01: assignment scores', exact: true });
const scoreReply = title => ({ student_id: student, section_id: section, enrollment_id: id(85), summary: { ...summaryDefaults, mode: 'points', percent_hundredths: 1000, coverage_hundredths: 5000, pending: 1, graded: 2, bonus_only: 1 },
    items: [{ ...scoreDefaults, title, earned_hundredths: 0, possible_hundredths: 1000 },
        { ...scoreDefaults, title: 'Fictional pending work', earned_hundredths: null, possible_hundredths: 1000 },
        { ...scoreDefaults, title: 'Fictional optional work', earned_hundredths: 100, possible_hundredths: 0, bonus_hundredths: 100 }] });
const gate = () => { let release; const pending = new Promise(resolve => { release = resolve; }); return { pending, release }; };

test('grade reader recovers records and open assignment scores independently without exposing server errors', async ({ page }) => {
    const mutations = await mockServices(page); let records = 0, scores = 0;
    await page.route('**/transcript/', route => ++records === 1
        ? route.fulfill({ status: 503, json: { error: 'Fictional private record trace.' } }) : route.fulfill({ json: { items: transcript } }));
    await page.route('**/scores/', route => ++scores === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional private score trace.' } }) : route.fulfill({ json: scoreReply('Recovered fictional assignment') }));
    await page.goto('/portal/student/grades/');
    await expect(page.getByRole('button', { name: 'Retry academic record', exact: true })).toBeVisible();
    await gradeButton(page).click(); const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible(); await expect(dialog.getByRole('alert')).toBeFocused();
    await dialog.getByRole('button', { name: 'Retry assignment scores', exact: true }).click(); await expect(dialog).toContainText('Recovered fictional assignment');
    await dialog.getByRole('button', { name: 'Close details', exact: true }).click(); await expect(gradeButton(page)).toBeFocused();
    await page.getByRole('button', { name: 'Retry academic record', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your unofficial academic record', exact: true })).toContainText('Algebra');
    expect(await page.locator('#campus-main').innerText()).not.toContain('private record trace');
    expect(await page.locator('#campus-dialog').innerText()).not.toContain('private score trace');
    expect({ records, scores }).toEqual({ records: 2, scores: 2 }); expect(mutations).toEqual([]);
});

test('grade reader distinguishes unknown credits, true zero scores, pending work and bonus-only assignments', async ({ page }) => {
    await mockServices(page);
    await page.route('**/transcript/', route => route.fulfill({ json: { items: [{ ...transcript[0], attempted_milli: null, completed_milli: 0 }] } }));
    await page.route('**/scores/', route => route.fulfill({ json: scoreReply('Fictional zero score') }));
    await page.goto('/portal/student/grades/');
    const record = page.getByRole('table', { name: 'Your unofficial academic record', exact: true });
    await expect(record.getByRole('row').nth(1)).toContainText('Not recorded');
    await expect(record.getByRole('row').nth(1).getByRole('cell').nth(3)).toHaveText('0');
    await gradeButton(page).click(); const scores = page.getByRole('table', { name: 'Your assignment scores', exact: true });
    await expect(scores.getByRole('row', { name: /Fictional zero score/ }).getByRole('cell').nth(1)).toHaveText('0');
    await expect(scores.getByRole('row', { name: /Fictional pending work/ })).toContainText('Not yet graded');
    await expect(scores.getByRole('row', { name: /Fictional optional work/ })).toContainText('Bonus only');
    await expect(page.getByRole('dialog')).toContainText('10.00%');
});

for (const source of ['record', 'scores']) for (const response of [401, 403, 404, 'malformed']) {
    test(`grade reader clears private records and the open score title after ${source} ${response}`, async ({ page }) => {
        await mockServices(page); const pending = gate(); let failed = false;
        const failure = route => response === 'malformed'
            ? route.fulfill({ json: { items: [{ title: 'Fictional private malformed fact' }], summary: {} } })
            : route.fulfill({ status: response, json: { error: 'Fictional private refusal details.' } });
        await page.route('**/transcript/', async route => {
            if (source === 'record' && !failed) { await pending.pending; failed = true; return failure(route); }
            return route.fulfill({ json: { items: transcript } });
        });
        await page.route('**/scores/', async route => {
            if (source === 'scores' && !failed) { await pending.pending; failed = true; return failure(route); }
            return route.fulfill({ json: scoreReply('Fictional private current score') });
        });
        await page.goto('/portal/student/grades/'); await gradeButton(page).click();
        const dialog = page.getByRole('dialog');
        if (source === 'record') await expect(dialog).toContainText('Fictional private current score');
        else await expect(dialog).toContainText('Loading the selected course');
        pending.release();
        if (response === 401) {
            await expect(page).toHaveURL(/\/login\//);
            expect(await page.locator('body').innerText()).not.toMatch(/Algebra|MATH\.101|Fictional private/);
            expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); return;
        }
        await expect(dialog).toContainText('Private grade and coursework details have been cleared');
        await expect(page.locator('#campus-dialog-title')).toHaveText('Assignment scores');
        expect(await page.locator('#campus-main').innerText()).not.toMatch(/Algebra|MATH\.101|Fictional private/);
        expect(await dialog.innerText()).not.toMatch(/MATH\.101|Fictional private|refusal/);
        await expect(gradeButton(page)).toHaveCount(0); await expect(dialog.getByRole('alert')).toBeFocused();
        await dialog.getByRole('button', { name: 'Close details', exact: true }).click();
        await page.getByRole('button', { name: 'Refresh grades and coursework', exact: true }).click();
        await expect(gradeButton(page)).toBeVisible();
    });
}

for (const stale of ['success', 'denied']) test(`grade reader discards a closed dialog's late ${stale} reply after reopening`, async ({ page }) => {
    await mockServices(page); const old = gate(); let calls = 0;
    await page.route('**/scores/', async route => {
        if (++calls === 1) {
            await old.pending; return stale === 'denied' ? route.fulfill({ status: 403, json: { error: 'Fictional old refusal.' } })
                : route.fulfill({ json: scoreReply('Fictional obsolete assignment') });
        }
        return route.fulfill({ json: scoreReply('Fictional current assignment') });
    });
    await page.goto('/portal/student/grades/'); await gradeButton(page).click();
    const dialog = page.getByRole('dialog'); await expect(dialog).toContainText('Loading the selected course');
    await dialog.getByRole('button', { name: 'Close details', exact: true }).click();
    await gradeButton(page).click(); await expect(dialog).toContainText('Fictional current assignment');
    old.release(); await expect.poll(() => calls).toBe(2); await page.waitForTimeout(100);
    await expect(dialog).toContainText('Fictional current assignment'); await expect(gradeButton(page)).toBeVisible();
    expect(await dialog.innerText()).not.toMatch(/obsolete|cleared|old refusal/);
});

test('registration status does not show a mismatched enrollment or clear an unrelated schedule draft', async ({ page }) => {
    const enrollment = id(91);
    await mockServices(page, { me: me => ({ ...me, students: me.students.map(learner => ({
        ...learner, enrollments: learner.enrollments.map(row => ({ ...row, id: enrollment })),
    })) }) });
    const path = `/portal/api/students/${student}/enrollment-outcomes/${enrollment}/`;
    await page.route(`**${path}`, route => route.fulfill({ json: {
        student_id: student, enrollment_id: id(92), course_code: 'PRIVATE', course_title: 'Fictional mismatched record',
        section_code: course.section_code, term_code: course.term_code, status: 'registered', effective_at: '2026-08-10T12:00:00Z',
    } }));
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Add to schedule', exact: true }).click();
    const opener = page.getByRole('button', { name: `View enrollment status for ${course.section_code}`, exact: true });
    await opener.press('Enter');
    const modal = page.getByRole('dialog');
    await expect(modal.getByRole('alert')).toHaveText('This enrollment status is unavailable to you.');
    await expect(modal.getByRole('alert')).toBeFocused();
    await expect(modal).not.toContainText('Fictional mismatched record');
    await expect(modal.getByRole('button', { name: 'Refresh enrollment status', exact: true })).toHaveCount(0);
    await page.keyboard.press('Escape');
    await expect(opener).toBeFocused();
    await expect(page.getByRole('region', { name: 'Your planned schedule', exact: true })).toContainText('1 of 10 sections selected');
});

test('registration coursework ignores a closed reader’s late scores and preserves the draft after access is refused', async ({ page }) => {
    await mockServices(page);
    const old = gate();
    let calls = 0;
    const path = `/portal/api/coursework/${section}/`;
    const reply = name => ({ ...scoreReply(name), section_id: section, section_code: course.section_code, course_code: course.course_code });
    await page.route(`**${path}`, async route => {
        if (++calls === 1) {
            await old.pending;
            return route.fulfill({ json: reply('Fictional obsolete assignment') });
        }
        if (calls === 2) return route.fulfill({ status: 403, json: { error: 'Fictional private refusal diagnostic' } });
        return route.fulfill({ json: reply('Fictional current assignment') });
    });
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Add to schedule', exact: true }).click();
    const opener = page.getByRole('table', { name: 'Your course registrations', exact: true })
        .getByRole('button', { name: 'MATH.101 · MATH.101.01: assignment scores', exact: true });
    const dialog = page.getByRole('dialog');
    await opener.press('Enter');
    await expect.poll(() => calls).toBe(1);
    await page.keyboard.press('Escape');
    await expect(opener).toBeFocused();
    await opener.press('Enter');
    await expect(dialog.getByRole('alert')).toHaveText('Assignment scores are unavailable for this enrollment.');
    await expect(dialog.getByRole('button', { name: 'Retry assignment scores', exact: true })).toHaveCount(0);
    const late = page.waitForResponse(response => response.url().endsWith(path) && response.status() === 200);
    old.release();
    await (await late).finished();
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(dialog).not.toContainText('Fictional obsolete assignment');
    await expect(dialog).not.toContainText('Fictional private refusal diagnostic');
    await dialog.getByRole('button', { name: 'Close details', exact: true }).press('Enter');
    await expect(opener).toBeFocused();
    await expect(page.getByRole('region', { name: 'Your planned schedule', exact: true })).toContainText('1 of 10 sections selected');
    await opener.press('Enter');
    await expect(dialog).toContainText('Fictional current assignment');
    expect(calls).toBe(3);
});

test('grade reader refresh gets fresh owned enrollment choices and ignores older record completions', async ({ page }) => {
    let contexts = 0, records = 0, scores = 0; const old = gate();
    await mockServices(page, { me: me => ++contexts === 1 ? me : { ...me, students: me.students.map(item => ({ ...item, enrollments: [] })) } });
    await page.route('**/transcript/', async route => {
        if (++records === 1) { await old.pending; return route.fulfill({ status: 403, json: { error: 'Fictional old owner refusal.' } }); }
        return route.fulfill({ json: { items: transcript } });
    });
    await page.route('**/scores/', route => { scores++; return route.fulfill({ json: scoreReply('Fictional retained handler') }); });
    await page.goto('/portal/student/grades/'); await expect(gradeButton(page)).toBeVisible();
    await gradeButton(page).evaluate(control => { window.oldGradeButton = control; });
    await page.getByRole('button', { name: 'Refresh grades and coursework', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your unofficial academic record', exact: true })).toContainText('Algebra');
    await expect(gradeButton(page)).toHaveCount(0); old.release(); await page.waitForTimeout(100);
    await page.evaluate(() => window.oldGradeButton.click()); expect(scores).toBe(0);
    await expect(page.locator('#campus-main')).not.toContainText('have been cleared'); expect(contexts).toBe(2);
});

test('grade reader retries failed overview context before displaying fresh no-record guidance', async ({ page }) => {
    let contexts = 0; await mockServices(page, { me: me => ++contexts > 1 ? { ...me, students: [] } : me });
    await page.goto('/portal/student/grades/'); await expect(gradeButton(page)).toBeVisible(); let fail = true;
    await page.route('**/portal/api/grade-context/', route => { if (fail) { fail = false; return route.fulfill({ status: 503, json: { error: 'Fictional private context trace.' } }); } return route.fallback(); });
    await page.getByRole('button', { name: 'Refresh grades and coursework', exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry grade overview', exact: true }); await expect(retry).toBeVisible();
    await expect(gradeButton(page)).toHaveCount(0); await retry.click();
    await expect(page.getByRole('heading', { name: 'Your academic story starts here.', exact: true })).toBeVisible();
    expect(await page.locator('#campus-main').innerText()).not.toMatch(/Algebra|private context trace/);
});

for (const leaving of ['pagehide', 'hidden', 'detached']) test(`grade reader ${leaving} clears pending scores and retained controls cannot issue another read`, async ({ page }) => {
    await mockServices(page); const pending = gate(); let calls = 0;
    await page.route('**/scores/', async route => { calls++; await pending.pending; return route.fulfill({ json: scoreReply('Fictional late private assignment') }); });
    await page.goto('/portal/student/grades/'); await gradeButton(page).click();
    await expect(page.getByRole('dialog')).toContainText('Loading the selected course');
    await page.locator('.student-grades-workspace').evaluate((root, leaving) => {
        window.oldGradeButton = root.querySelector('button');
        if (leaving === 'pagehide') dispatchEvent(new Event('pagehide')); else if (leaving === 'hidden') root.hidden = true; else root.remove();
    }, leaving);
    pending.release(); await page.waitForTimeout(100); await page.evaluate(() => window.oldGradeButton.click());
    expect(calls).toBe(1); expect(await page.locator('#campus-dialog').innerText()).not.toMatch(/MATH\.101|Fictional late private/);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

for (const theme of ['campus-harbor', 'campus-quad', 'campus-horizon']) test(`grade reader ${theme} supports keyboard recovery, doubled text and 320px reflow`, async ({ page }) => {
    await mockServices(page); let calls = 0;
    await page.route('**/scores/', route => ++calls === 1 ? route.fulfill({ status: 503, json: { error: 'Fictional private unavailable scores.' } }) : route.fulfill({ json: scoreReply('Fictional accessible assignment') }));
    await page.setViewportSize({ width: 320, height: 950 }); await page.goto(`/portal/student/grades/?theme=${theme}`);
    const original = await page.locator('html').evaluate(element => parseFloat(getComputedStyle(element).fontSize));
    await page.addStyleTag({ content: `html { font-size: ${original * 2}px !important; }` });
    await expect(page.getByRole('table', { name: 'Your unofficial academic record', exact: true })).toBeVisible();
    await gradeButton(page).focus(); await page.keyboard.press('Enter');
    const dialog = page.getByRole('dialog'); await expect(dialog.getByRole('button', { name: 'Retry assignment scores', exact: true })).toBeVisible();
    await expect(dialog.getByRole('alert')).toBeFocused(); await page.keyboard.press('Tab');
    await expect(dialog.getByRole('button', { name: 'Retry assignment scores', exact: true })).toBeFocused();
    await page.keyboard.press('Enter'); await expect(dialog).toContainText('Fictional accessible assignment');
    await expect(dialog.getByRole('region', { name: 'Your assignment scores', exact: true })).toBeFocused();
    await accessible(page); expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.screenshot({ path: `test-results/grades-${theme}-320-double.png`, fullPage: true });
    await dialog.getByRole('button', { name: 'Close details', exact: true }).click(); await expect(gradeButton(page)).toBeFocused(); await accessible(page);
});

test('grade reader repeated retained course clicks start only the current open score read', async ({ page }) => {
    await mockServices(page); const pending = gate(); let calls = 0;
    await page.route('**/scores/', async route => { calls++; await pending.pending; return route.fulfill({ json: scoreReply('Fictional single current assignment') }); });
    await page.goto('/portal/student/grades/');
    await gradeButton(page).evaluate(control => { control.click(); control.click(); });
    await expect(page.getByRole('dialog')).toContainText('Loading the selected course');
    await gradeButton(page).evaluate(control => control.click()); pending.release();
    await expect(page.getByRole('dialog')).toContainText('Fictional single current assignment'); expect(calls).toBe(1);
});

test('Grades distinguishes saved excusals, unmarked excusals, drops and uncapped bonus work', async ({ page }) => {
    await mockServices(page);
    const reply = scoreReply('Counted work');
    const category = { title: 'Projects', weight_hundredths: 10000, assignments: 6, graded: 3, dropped: 1,
        excused: 2, drop_lowest: 1, coverage_hundredths: 10000, percent_hundredths: 11000 };
    Object.assign(reply.summary, { ...category, mode: 'category', categories: [category], graded: 2,
        bonus_only: 2, bonus_pending: 1, pending: 0, bonus_enabled: true, bonus_earned_hundredths: 100 });
    reply.items = [
        { title: 'Counted work', earned_hundredths: 1000 },
        { title: 'Optional credit', earned_hundredths: 100, possible_hundredths: 0, bonus_hundredths: 100 },
        { title: 'Optional pending', earned_hundredths: null, possible_hundredths: 0, bonus_hundredths: 100 },
        { title: 'Dropped project', earned_hundredths: 0, dropped: true },
        { title: 'Saved project', earned_hundredths: 300, excused: true },
        { title: 'Unmarked project', earned_hundredths: null, excused: true },
    ].map(item => ({ ...scoreDefaults, category_title: category.title, category_weight_hundredths: 10000,
        possible_hundredths: 1000, category_drop_lowest: 1, ...item }));
    await page.route('**/scores/', route => route.fulfill({ json: reply }));
    await page.goto('/portal/student/grades/');
    await gradeButton(page).press('Enter');
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('110.00%');
    await expect(dialog.getByRole('row', { name: /Unmarked project/ })).toContainText('No mark recorded');
    await expect(dialog.getByRole('row', { name: /Saved project/ }).getByRole('cell').nth(1)).toHaveText('3');
    await expect(dialog.getByRole('row', { name: /Dropped project/ })).toContainText('Dropped from average');
    await expect(dialog).toContainText('1 optional scores not entered');
});

for (const [problem, change] of Object.entries({
    'score above the limit': reply => reply.items[0].earned_hundredths = 1001,
    'missing bonus allowance': reply => reply.items[2].bonus_hundredths = 0,
    'overstated coverage': reply => reply.summary.coverage_hundredths = 10001,
    'missing pending work': reply => reply.summary.pending = 0,
    'dropped pending assignment': reply => reply.items[1].dropped = true,
    'average without graded regular work': reply => {
        reply.items[0].earned_hundredths = null;
        Object.assign(reply.summary, { graded: 1, pending: 2, coverage_hundredths: 0 });
    },
})) test('coursework refresh clears private marks for ' + problem, async ({ page }) => {
    await mockServices(page);
    const reply = { ...scoreReply('Private prior score'), course_code: course.course_code, section_code: course.section_code };
    await page.route(`**/portal/api/coursework/${section}/`, route => route.fulfill({ json: reply }));
    await page.goto(`/portal/student/coursework/${section}/`);
    const content = page.locator('#campus-service-content');
    await expect(content).toContainText('Private prior score');
    change(reply);
    await content.getByRole('button', { name: 'Refresh assignment scores', exact: true }).press('Enter');
    await expect(content.getByRole('alert')).toBeFocused();
    await expect(content).not.toContainText('Private prior score');
    await expect(content.getByRole('table')).toHaveCount(0);
});

test('grade reader rejects malformed nested calculation details before presenting private scores', async ({ page }) => {
    await mockServices(page);
    await page.route('**/scores/', route => route.fulfill({ json: { ...scoreReply('Fictional malformed private score'),
        summary: { ...scoreReply('').summary, mode: 'category', categories: [null] } } }));
    await page.goto('/portal/student/grades/'); await gradeButton(page).click();
    await expect(page.getByRole('dialog')).toContainText('Private grade and coursework details have been cleared');
    await expect(page.locator('#campus-dialog-title')).toHaveText('Assignment scores');
    expect((await page.locator('#campus-main, #campus-dialog').allTextContents()).join(' ')).not.toContain('Fictional malformed private score');
});

const statementReply = (balance = 15000, extra = {}) => ({ id: account, currency: 'USD', balance_minor: balance,
    entries: [{ type: 'charge', minor: 15000, currency: 'USD', reversed: false, charge_source_label: 'Fictional private course charge' }], ...extra });
const accountStatement = page => page.getByRole('button', { name: 'View statement', exact: true });
const accountsRefresh = page => page.getByRole('button', { name: 'Refresh balances and accounts', exact: true });
const paymentOptions = { enabled: true, methods: ['card'], pending: null, available_minor: 20000 };

for (const kind of ['statement', 'payment']) test(`account reader ${kind} failures open a focused exact retry while invoice failure leaves account actions usable`, async ({ page }) => {
    const mutations = await mockServices(page); let statements = 0, payments = 0;
    await page.route('**/portal/api/tuition/bills/**', route => route.fulfill({ status: 503, json: { error: 'Fictional private bill failure.' } }));
    await page.route(`**/portal/api/accounts/${account}/`, route => ++statements === 1 && kind === 'statement'
        ? route.fulfill({ status: 503, json: { error: 'Fictional private statement trace.' } }) : route.fulfill({ json: statementReply() }));
    await page.route('**/portal/api/payments/status/**', route => ++payments === 1 && kind === 'payment'
        ? route.fulfill({ status: 409, json: { error: 'Fictional private payment trace.' } }) : route.fulfill({ json: { enabled: false } }));
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: kind === 'statement' ? 'View statement' : 'Pay bill', exact: true }).click();
    const dialog = page.getByRole('dialog'); await expect(dialog.getByRole('alert')).toBeFocused();
    const retry = dialog.getByRole('button', { name: kind === 'statement' ? 'Retry account statement' : 'Retry payment options', exact: true });
    await retry.focus(); await page.keyboard.press('Enter');
    await expect(dialog).toContainText(kind === 'statement' ? 'Fictional private course charge' : 'Online payment setup is not yet available.');
    expect(await dialog.innerText()).not.toMatch(/private.*trace|private bill failure/);
    expect(statements).toBe(2); expect(payments).toBe(kind === 'statement' ? 0 : 2); expect(mutations).toEqual([]);
    await dialog.getByRole('button', { name: 'Close details', exact: true }).click();
    await expect(page.getByRole('button', { name: kind === 'statement' ? 'View statement' : 'Pay bill', exact: true })).toBeFocused();
});

test('account reader payment setup uses the verified current balance and separate available amount without inferring a payment', async ({ page }) => {
    const mutations = await mockServices(page); let statements = 0, payments = 0;
    await page.route(`**/portal/api/accounts/${account}/`, route => { statements++; return route.fulfill({ json: statementReply(27500) }); });
    await page.route('**/portal/api/payments/status/**', route => { payments++; return route.fulfill({ json: paymentOptions }); });
    await page.goto('/portal/student/accounts/?checkout=returned');
    await expect(page.locator('.student-accounts-workspace')).toContainText('Returning from checkout does not confirm payment');
    await page.getByRole('button', { name: 'Pay bill', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('$275.00');
    await expect(page.getByLabel('Payment amount', { exact: true })).toHaveValue('200');
    await expect(page.getByLabel('Payment amount', { exact: true })).toHaveAttribute('max', '200');
    expect({ statements, payments }).toEqual({ statements: 1, payments: 1 }); expect(mutations).toEqual([]);
});

for (const pending of [null, { amount_minor: 1000, collection: 'ach', state: 'processing', can_resume: false }]) {
    test(`account reader preserves ${pending ? 'a bank reservation' : 'zero availability'} without offering an additional payment`, async ({ page }) => {
        const mutations = await mockServices(page);
        await page.route(`**/portal/api/accounts/${account}/`, route => route.fulfill({ json: statementReply() }));
        await page.route('**/portal/api/payments/status/**', route => route.fulfill({ json: { ...paymentOptions, available_minor: 0, pending } }));
        await page.goto('/portal/student/accounts/'); await page.getByRole('button', { name: 'Pay bill', exact: true }).click();
        await expect(page.getByRole('dialog').getByRole('heading', { name: 'Review your account payment', exact: true })).toBeVisible();
        await expect(page.getByLabel('Payment amount', { exact: true })).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Continue to secure checkout', exact: true })).toHaveCount(0); expect(mutations).toEqual([]);
    });
}

for (const kind of ['statement', 'payment']) for (const failure of [401, 403, 404, 'account', 'currency', 'malformed']) {
    test(`account reader ${kind} ${failure} clears private balances, invoice context, actions and account-specific title`, async ({ page }) => {
        await mockServices(page);
        const malformed = failure === 'account' ? statementReply(15000, { id: id(80) })
            : failure === 'currency' ? statementReply(15000, { currency: 'EUR' }) : statementReply(15000, { entries: [{ type: 'charge', minor: null }] });
        await page.route(`**/portal/api/accounts/${account}/`, route => typeof failure === 'number'
            ? route.fulfill({ status: failure, json: { error: 'Fictional private financial refusal.' } }) : route.fulfill({ json: malformed }));
        await page.goto('/portal/student/accounts/');
        await page.getByRole('button', { name: kind === 'statement' ? 'View statement' : 'Pay bill', exact: true }).click();
        if (failure === 401) {
            await expect(page).toHaveURL(/\/login\//); expect(await page.locator('body').innerText()).not.toMatch(/26\/FA|\$150.00|private financial refusal/); return;
        }
        const dialog = page.getByRole('dialog'); await expect(dialog).toContainText('Private account details have been cleared');
        await expect(dialog.getByRole('alert')).toBeFocused(); await expect(page.locator('#campus-dialog-title')).toHaveText('Student account');
        await expect(accountStatement(page)).toHaveCount(0); await expect(page.locator('.student-accounts-workspace')).not.toContainText('$150.00');
        expect(await dialog.innerText()).not.toMatch(/26\/FA|private financial refusal|course charge/);
        await expect(page.getByRole('button', { name: 'Pay bill', exact: true })).toHaveCount(0);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    });
}

test('account reader refuses malformed payment choices before creating a checkout form', async ({ page }) => {
    await mockServices(page); await page.route(`**/portal/api/accounts/${account}/`, route => route.fulfill({ json: statementReply() }));
    await page.route('**/portal/api/payments/status/**', route => route.fulfill({ json: { ...paymentOptions, available_minor: null } }));
    await page.goto('/portal/student/accounts/'); await page.getByRole('button', { name: 'Pay bill', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('Private account details have been cleared'); await expect(page.getByLabel('Payment amount')).toHaveCount(0);
});

for (const late of ['success', 'denied']) test(`account reader ignores a closed statement's late ${late} while a different currency account is selected`, async ({ page }) => {
    const second = id(82), old = gate(); let firstCalls = 0;
    await mockServices(page, { me: me => ({ ...me, accounts: [...me.accounts, { ...me.accounts[0], id: second, currency: 'EUR' }] }) });
    await page.route(`**/portal/api/accounts/${account}/`, async route => { firstCalls++; await old.pending;
        return late === 'denied' ? route.fulfill({ status: 403, json: { error: 'Fictional obsolete private refusal.' } }) : route.fulfill({ json: statementReply(99900) }); });
    await page.route(`**/portal/api/accounts/${second}/`, route => route.fulfill({ json: statementReply(12500, { id: second, currency: 'EUR', entries: [] }) }));
    await page.goto('/portal/student/accounts/'); await accountStatement(page).nth(0).click(); const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('Loading the selected account'); await dialog.getByRole('button', { name: 'Close details', exact: true }).click();
    await accountStatement(page).nth(1).click(); await expect(dialog).toContainText('€125.00'); old.release(); await page.waitForTimeout(100);
    await expect(dialog).toContainText('€125.00'); expect(await dialog.innerText()).not.toMatch(/999|cleared|obsolete/); expect(firstCalls).toBe(1);
});

test('account reader overview retry gets fresh account membership and retired controls cannot read removed accounts', async ({ page }) => {
    let reads = 0, contexts = 0; await mockServices(page, { me: me => ++contexts === 1 ? me : { ...me, accounts: [] } });
    await page.route(`**/portal/api/accounts/${account}/`, route => { reads++; return route.fulfill({ json: statementReply() }); });
    await page.goto('/portal/student/accounts/'); await expect(accountStatement(page)).toBeVisible();
    await accountStatement(page).evaluate(control => { window.retiredAccountAction = control; }); let fail = true;
    await page.route('**/portal/api/accounts/context/', route => { if (fail) { fail = false; return route.fulfill({ status: 503, json: { error: 'Fictional private context trace.' } }); } return route.fallback(); });
    await accountsRefresh(page).click(); await expect(page.getByRole('button', { name: 'Retry account overview', exact: true })).toBeVisible();
    await expect(accountStatement(page)).toHaveCount(0); await page.getByRole('button', { name: 'Retry account overview', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'A clear starting point.', exact: true })).toBeVisible();
    await page.evaluate(() => window.retiredAccountAction.click()); expect(reads).toBe(0); expect(contexts).toBe(2);
    expect(await page.locator('.student-accounts-workspace').innerText()).not.toMatch(/\$150.00|private context trace/);
});

test('account reader refreshed negative balance stays an account credit and zero stays a current balance', async ({ page }) => {
    let contexts = 0; await mockServices(page, { me: me => ({ ...me, accounts: me.accounts.map(item => ({ ...item, balance_minor: ++contexts === 1 ? -2500 : 0 })) }) });
    await page.goto('/portal/student/accounts/'); await expect(page.locator('.student-accounts-workspace')).toContainText('$25.00');
    await expect(page.getByRole('button', { name: 'Pay bill', exact: true })).toHaveCount(0);
    await accountsRefresh(page).click(); await expect(page.locator('.student-accounts-workspace')).toContainText('$0.00');
    await expect(page.getByRole('button', { name: 'Pay bill', exact: true })).toHaveCount(0);
});

for (const leaving of ['pagehide', 'hidden', 'detached']) test(`account reader ${leaving} clears pending private reads and prevents retained actions`, async ({ page }) => {
    const pending = gate(); let reads = 0; await mockServices(page);
    await page.route(`**/portal/api/accounts/${account}/`, async route => { reads++; await pending.pending; return route.fulfill({ json: statementReply(99900) }); });
    await page.goto('/portal/student/accounts/'); await accountStatement(page).click(); await expect(page.getByRole('dialog')).toContainText('Loading the selected account');
    await page.locator('.student-accounts-workspace').evaluate((root, leaving) => {
        window.retiredAccountAction = [...root.querySelectorAll('button')].find(button => button.textContent === 'View statement');
        if (leaving === 'pagehide') dispatchEvent(new Event('pagehide')); else if (leaving === 'hidden') root.hidden = true; else root.remove();
    }, leaving);
    pending.release(); await page.waitForTimeout(100); await page.evaluate(() => window.retiredAccountAction.click());
    expect(reads).toBe(1); expect(await page.locator('#campus-dialog').innerText()).not.toMatch(/26\/FA|999/);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

for (const theme of ['campus-harbor', 'campus-quad', 'campus-horizon']) test(`account reader ${theme} supports keyboard retry, doubled text and narrow statement scrolling`, async ({ page }) => {
    await mockServices(page); let reads = 0;
    await page.route(`**/portal/api/accounts/${account}/`, route => ++reads === 1 ? route.fulfill({ status: 503, json: { error: 'Fictional private trace.' } })
        : route.fulfill({ json: statementReply(12500, { entries: [...statementReply().entries, { type: 'charge_credit', minor: 2500, currency: 'USD', reversed: false }] }) }));
    await page.setViewportSize({ width: 320, height: 950 }); await page.goto(`/portal/student/accounts/?theme=${theme}`);
    const original = await page.locator('html').evaluate(element => parseFloat(getComputedStyle(element).fontSize));
    await page.addStyleTag({ content: `html { font-size: ${original * 2}px !important; }` });
    await accountStatement(page).focus(); await page.keyboard.press('Enter'); const dialog = page.getByRole('dialog');
    await expect(dialog.getByRole('alert')).toBeFocused(); await page.keyboard.press('Tab');
    await expect(dialog.getByRole('button', { name: 'Retry account statement', exact: true })).toBeFocused(); await page.keyboard.press('Enter');
    const result = dialog.getByRole('region', { name: 'Your student account entries', exact: true }); await expect(result).toBeFocused();
    await expect(result).toContainText('-$25.00'); await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await result.focus(); await result.scrollIntoViewIfNeeded(); await page.screenshot({ path: `test-results/accounts-${theme}-320-double.png`, fullPage: true });
    await dialog.getByRole('button', { name: 'Close details', exact: true }).click(); await expect(accountStatement(page)).toBeFocused(); await accessible(page);
});

test('account reader discards closed payment availability and cannot replace a later statement with checkout', async ({ page }) => {
    const pending = gate(); let payments = 0; await mockServices(page);
    await page.route(`**/portal/api/accounts/${account}/`, route => route.fulfill({ json: statementReply() }));
    await page.route('**/portal/api/payments/status/**', async route => { payments++; await pending.pending; return route.fulfill({ json: paymentOptions }); });
    await page.goto('/portal/student/accounts/'); await page.getByRole('button', { name: 'Pay bill', exact: true }).click();
    await expect.poll(() => payments).toBe(1); const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', { name: 'Close details', exact: true }).click(); await accountStatement(page).click();
    await expect(dialog).toContainText('Fictional private course charge'); pending.release(); await page.waitForTimeout(100);
    await expect(dialog).toContainText('Fictional private course charge'); await expect(page.getByLabel('Payment amount')).toHaveCount(0);
});

test('account reader repeated course-account controls issue only one current statement read', async ({ page }) => {
    const pending = gate(); let reads = 0; await mockServices(page);
    await page.route(`**/portal/api/accounts/${account}/`, async route => { reads++; await pending.pending; return route.fulfill({ json: statementReply() }); });
    await page.goto('/portal/student/accounts/'); await accountStatement(page).evaluate(control => { control.click(); control.click(); });
    await expect(page.getByRole('dialog')).toContainText('Loading the selected account');
    await accountStatement(page).evaluate(control => control.click()); pending.release();
    await expect(page.getByRole('dialog')).toContainText('Fictional private course charge'); expect(reads).toBe(1);
});

test('account reader malformed refreshed membership clears all account choices before starting dependent reads', async ({ page }) => {
    let contexts = 0; await mockServices(page, { me: me => ++contexts === 1 ? me : { ...me, accounts: [me.accounts[0], me.accounts[0]] } });
    await page.goto('/portal/student/accounts/'); await expect(accountStatement(page)).toBeVisible(); await accountsRefresh(page).click();
    await expect(page.locator('.student-accounts-workspace')).toContainText('Private account details have been cleared');
    await expect(accountStatement(page)).toHaveCount(0); await expect(page.getByRole('button', { name: 'Pay bill', exact: true })).toHaveCount(0);
});

test('account reader recovers initial owner-context failure before loading private account or invoice details', async ({ page }) => {
    await mockServices(page); let fail = true;
    await page.route('**/portal/api/accounts/context/', route => { if (fail) { fail = false; return route.fulfill({ status: 503, json: { error: 'Fictional initial owner trace.' } }); } return route.fallback(); });
    await page.goto('/portal/student/accounts/'); const retry = page.getByRole('button', { name: 'Retry account overview', exact: true });
    await expect(retry).toBeVisible(); await expect(accountStatement(page)).toHaveCount(0);
    await retry.focus(); await page.keyboard.press('Enter'); await expect(accountStatement(page)).toBeVisible();
    expect(await page.locator('.student-accounts-workspace').innerText()).not.toContain('initial owner trace');
});

const planRegion = page => page.getByRole('region', { name: 'Your planned schedule', exact: true });
const planPursuit = page => page.getByLabel('Program pursuit for this schedule', { exact: true });
const planReview = page => page.getByRole('button', { name: 'Review schedule', exact: true });
const pursuitPage = route => ({
    student_id: new URL(route.request().url()).pathname.split('/')[4],
    after: JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')).after,
});
const programChoice = (key = 17, code = 'BS.CS') => ({ id: id(key), program_code: code, program_title: 'Fictional current program', term_code: '26/FA', status: 'active' });

test('a standing return finds an older owned pursuit only through manual paging', async ({ page }) => {
    await mockServices(page);
    const cursors = [];
    let privateReads = 0;
    await page.route('**/programs/**/standing/', route => { privateReads++; return route.abort(); });
    await page.route('**/degree-programs/', route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        cursors.push(data.after);
        return route.fulfill({ json: data.after
            ? { ...pursuitPage(route), items: [programChoice(18, 'SECOND')], next_after: null }
            : { ...pursuitPage(route), items: [programChoice()], next_after: id(17) } });
    });
    await page.goto(`/portal/student/progress/#pursuit-${student}-${id(18)}`);
    await expect(page.getByRole('status').filter({ hasText: 'The original pursuit is not on this page.' })).toBeFocused();
    expect(cursors).toEqual([null]);
    await page.getByRole('button', { name: 'More program pursuits', exact: true }).press('Enter');
    await expect(page.getByRole('button', { name: /^Review progress · SECOND/ })).toBeFocused();
    await expect(page).toHaveURL(/\/portal\/student\/progress\/$/);
    expect(cursors).toEqual([null, id(17)]);
    expect(privateReads).toBe(0);
});

test('a standing return does not substitute another pursuit when the original is unlisted', async ({ page }) => {
    await mockServices(page);
    await page.route('**/degree-programs/', route => route.fulfill({ json: { ...pursuitPage(route), items: [programChoice()], next_after: null } }));
    await page.goto(`/portal/student/progress/#pursuit-${student}-${id(90)}`);
    await expect(page.getByRole('status').filter({ hasText: 'The original pursuit is not listed in Degree progress.' })).toBeFocused();
    await expect(page.getByRole('button', { name: /^Review progress ·/ })).not.toBeFocused();
    await expect(page).toHaveURL(/\/portal\/student\/progress\/$/);
});
const resultCourse = (key = 5, code = 'MATH.101') => ({ ...course, id: id(key), course_code: code, section_code: `${code}.01` });
const findSections = page => page.getByRole('button', { name: 'Find sections', exact: true });

test('registration discovery initial course failure leaves owned registrations and the pursuit planner available', async ({ page }) => {
    await mockServices(page); let reads = 0;
    await page.route('**/portal/api/courses/**', route => ++reads === 1 ? route.fulfill({ status: 503, json: { error: 'Fictional private catalog trace.' } })
        : route.fulfill({ json: { items: [course], next_after: null } }));
    await page.goto('/portal/student/registration/');
    await expect(page.getByRole('table', { name: 'Your course registrations', exact: true })).toContainText('MATH.101');
    await expect(planPursuit(page)).toBeEnabled(); await expect(planRegion(page)).toContainText('Plan your schedule');
    const retry = page.getByRole('button', { name: 'Retry course search', exact: true }); await expect(retry).toBeVisible();
    await retry.focus(); await page.keyboard.press('Enter'); await expect(page.getByRole('button', { name: 'Add to schedule', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Add to schedule', exact: true }).click(); await expect(planRegion(page)).toContainText('1 of 10 sections selected');
    await expect(planReview(page)).toBeEnabled(); expect(reads).toBe(2); expect(await page.locator('#campus-main').innerText()).not.toContain('private catalog trace');
});

test('registration discovery retries current pursuit choices without losing selected course sections', async ({ page }) => {
    await mockServices(page); let reads = 0;
    await page.route('**/degree-programs/', route => ++reads === 1 ? route.fulfill({ status: 409, json: { error: 'Fictional private program trace.' } })
        : route.fulfill({ json: { ...pursuitPage(route), items: [programChoice()], next_after: null } }));
    await page.goto('/portal/student/registration/'); await page.getByRole('button', { name: 'Add to schedule', exact: true }).click();
    await expect(planReview(page)).toBeDisabled(); await expect(planRegion(page)).toContainText('1 of 10 sections selected');
    await planRegion(page).getByRole('button', { name: 'Retry program choices', exact: true }).click();
    await expect(planReview(page)).toBeEnabled(); await expect(planPursuit(page)).toBeFocused();
    await expect(planRegion(page)).toContainText('MATH.101'); expect(reads).toBe(2);
});

test('registration discovery uses the same local program retry before an individual eligibility review', async ({ page }) => {
    const mutations = await mockServices(page); let reads = 0;
    await page.route('**/degree-programs/', route => ++reads === 2 ? route.fulfill({ status: 503, json: { error: 'Fictional private individual source trace.' } })
        : route.fulfill({ json: { ...pursuitPage(route), items: [programChoice()], next_after: null } }));
    await page.goto('/portal/student/registration/'); await expect(planPursuit(page)).toBeEnabled();
    await page.getByRole('button', { name: 'Review & register', exact: true }).click(); const dialog = page.getByRole('dialog');
    await expect(dialog.getByRole('alert')).toBeFocused(); await expect(dialog.getByRole('button', { name: 'Confirm registration', exact: true })).toBeDisabled();
    await dialog.getByRole('button', { name: 'Retry program choices', exact: true }).click();
    await expect(dialog.getByRole('button', { name: 'Confirm registration', exact: true })).toBeEnabled(); expect(reads).toBe(3);
    expect(mutations.filter(item => item.path === '/portal/api/registration/review/')).toHaveLength(1);
    expect(await dialog.innerText()).not.toContain('private individual source trace');
    await dialog.getByLabel('Program pursuit for this registration', { exact: true }).selectOption('');
    await expect(dialog.getByRole('button', { name: 'Confirm registration', exact: true })).toBeDisabled();
});

test('registration discovery retries the exact failed pursuit cursor and keeps the deliberate earlier choice', async ({ page }) => {
    await mockServices(page); let fail = true; const pages = [];
    await page.route('**/degree-programs/', route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')); pages.push(data.after);
        if (data.after && fail) { fail = false; return route.fulfill({ status: 503, json: { error: 'Fictional private next-page trace.' } }); }
        return route.fulfill({ json: data.after ? { ...pursuitPage(route), items: [programChoice(18, 'SECOND')], next_after: null }
            : { ...pursuitPage(route), items: [programChoice()], next_after: id(17) } });
    });
    await page.goto('/portal/student/registration/'); await expect(planPursuit(page)).toBeEnabled(); await planPursuit(page).selectOption(id(17));
    await page.getByRole('button', { name: 'Add to schedule', exact: true }).click();
    await planRegion(page).getByRole('button', { name: 'Load more program pursuits', exact: true }).click();
    await expect(planReview(page)).toBeDisabled(); await planRegion(page).getByRole('button', { name: 'Retry program choices', exact: true }).click();
    await expect(planPursuit(page)).toHaveValue(id(17)); await expect(planReview(page)).toBeEnabled(); expect(pages).toEqual([null, id(17), id(17)]);
    await expect(planRegion(page)).toContainText('1 of 10 sections selected');
});

for (const stale of ['success', 'denied']) test(`registration discovery ignores an earlier student's late ${stale} program response`, async ({ page }) => {
    const old = gate(); await mockServices(page, { me: me => ({ ...me, students: [...me.students, { ...me.students[0], id: id(81), enrollments: [] }] }) });
    await page.route('**/degree-programs/', async route => {
        if (route.request().url().includes(`/${student}/`)) { await old.pending; return stale === 'denied'
            ? route.fulfill({ status: 403, json: { error: 'Fictional obsolete owner refusal.' } }) : route.fulfill({ json: { ...pursuitPage(route), items: [programChoice(17, 'OLD')], next_after: null } }); }
        return route.fulfill({ json: { ...pursuitPage(route), items: [programChoice(18, 'CURRENT')], next_after: null } });
    });
    await page.goto('/portal/student/registration/'); const owner = planRegion(page).getByLabel('Student record', { exact: true });
    await owner.selectOption(student); await owner.selectOption(id(81)); await expect(planPursuit(page)).toHaveValue(id(18)); old.release(); await page.waitForTimeout(100);
    await expect(planPursuit(page)).toHaveValue(id(18)); await expect(planRegion(page)).not.toContainText('OLD');
    await expect(page.locator('#campus-main')).not.toContainText('have been cleared');
});

for (const failure of [401, 403, 404, 'malformed', 'cursor', 'student', 'page', 'last']) test(`registration discovery private pursuit ${failure} clears parent records and draft choices`, async ({ page }) => {
    await mockServices(page);
    await page.route('**/degree-programs/', route => {
        const after = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')).after;
        if (['student', 'page', 'last'].includes(failure)) {
            const json = { ...pursuitPage(route), items: [programChoice()], next_after: null };
            if (failure === 'student') json.student_id = id(99);
            if (failure === 'page') json.after = id(99);
            if (failure === 'last') json.next_after = id(99);
            return route.fulfill({ json });
        }
        return typeof failure === 'number' ? route.fulfill({ status: failure, json: { error: 'Fictional private refused choice.' } })
            : route.fulfill({ json: failure === 'malformed' ? { ...pursuitPage(route), items: [{ id: 'invalid', status: 'active' }], next_after: null }
                : { ...pursuitPage(route), items: [programChoice(after ? 18 : 17)], next_after: id(17) } });
    });
    await page.goto('/portal/student/registration/');
    if (failure === 'cursor') await planRegion(page).getByRole('button', { name: 'Load more program pursuits', exact: true }).click();
    if (failure === 401) { await expect(page).toHaveURL(/\/login\//); return; }
    await expect(page.getByRole('alert')).toContainText('Private registration details and your schedule draft have been cleared');
    await expect(page.getByRole('table', { name: 'Your course registrations', exact: true })).toHaveCount(0);
    await expect(planPursuit(page)).toHaveCount(0); await expect(page.getByRole('button', { name: 'Add to schedule', exact: true })).toHaveCount(0);
});

for (const stale of ['success', 'denied']) test(`registration discovery ignores a superseded catalog ${stale} without changing the latest search`, async ({ page }) => {
    const old = gate(); await mockServices(page);
    await page.route('**/portal/api/courses/**', async route => {
        if (!new URL(route.request().url()).searchParams.get('q')) { await old.pending; return stale === 'denied'
            ? route.fulfill({ status: 403, json: { error: 'Fictional old catalog refusal.' } }) : route.fulfill({ json: { items: [resultCourse(5, 'OLD.101')], next_after: null } }); }
        return route.fulfill({ json: { items: [resultCourse(6, 'CURRENT.101')], next_after: null } });
    });
    await page.goto('/portal/student/registration/'); await page.getByLabel('Course code or title', { exact: true }).fill('CURRENT'); await findSections(page).click();
    await expect(page.locator('.registration-discovery')).toContainText('CURRENT.101'); old.release(); await page.waitForTimeout(100);
    await expect(page.locator('.registration-discovery')).not.toContainText('OLD.101'); await expect(planRegion(page)).toBeVisible();
});

test('registration discovery retries the submitted search and cursor despite later unsubmitted filter edits', async ({ page }) => {
    await mockServices(page); let fail = true; const reads = [];
    await page.route('**/portal/api/courses/**', route => {
        const q = new URL(route.request().url()).searchParams; reads.push(Object.fromEntries(q));
        if (q.get('after') && fail) { fail = false; return route.fulfill({ status: 503, json: { error: 'Fictional private page trace.' } }); }
        return route.fulfill({ json: q.get('after') ? { items: [resultCourse(6, 'MATH.102')], next_after: null }
            : { items: [resultCourse()], next_after: id(5) } });
    });
    await page.goto('/portal/student/registration/?term=' + term); await page.getByRole('button', { name: 'Add to schedule', exact: true }).click();
    await page.getByLabel('Course code or title', { exact: true }).fill('Unsubmitted changes');
    await page.getByRole('button', { name: 'Show more sections', exact: true }).click();
    await page.getByRole('button', { name: 'Retry course search', exact: true }).click();
    await expect(page.locator('.registration-discovery')).toContainText('MATH.102');
    expect(reads).toEqual([{ term, q: '', section: '', after: '' }, { term, q: '', section: '', after: id(5) }, { term, q: '', section: '', after: id(5) }]);
    await expect(planRegion(page)).toContainText('1 of 10 sections selected');
});

for (const bad of ['duplicate', 'cursor', 'quantity', 'term']) test(`registration discovery rejects ${bad} results without discarding a valid schedule draft`, async ({ page }) => {
    await mockServices(page); let badPage = false;
    await page.route('**/portal/api/courses/**', route => route.fulfill({ json: !badPage ? { items: [course], next_after: null }
        : { items: bad === 'duplicate' ? [course, course] : [{ ...course, ...(bad === 'quantity' ? { credits_milli: null } : {}), ...(bad === 'term' ? { term_id: id(85) } : {}) }], next_after: bad === 'cursor' ? 'invalid' : null } }));
    await page.goto('/portal/student/registration/?term=' + term); await page.getByRole('button', { name: 'Add to schedule', exact: true }).click(); badPage = true;
    await findSections(page).click(); await expect(page.locator('.registration-discovery')).toContainText('Course results could not be verified');
    await expect(planRegion(page)).toContainText('1 of 10 sections selected'); await expect(planReview(page)).toBeEnabled();
});

test('registration discovery accepts lossless driver integer strings and preserves exact selected-section recovery', async ({ page }) => {
    await mockServices(page); const reads = []; let failed = true;
    await page.route('**/portal/api/courses/**', route => { reads.push(new URL(route.request().url()).searchParams.get('section'));
        if (failed) { failed = false; return route.fulfill({ status: 409, json: { error: 'Fictional unavailable selected section.' } }); }
        return route.fulfill({ json: { items: [{ ...course, capacity: '25', enrolled: '8', credits_milli: '3000', fee_minor: '15000' }], next_after: null } }); });
    await page.goto('/portal/student/registration/?section=' + section); await page.getByRole('button', { name: 'Retry course search', exact: true }).click();
    await expect(page.locator('.registration-discovery')).toContainText('3 credits'); expect(reads).toEqual([section, section]);
});

test('registration discovery retries the initial owned overview before loading any dependent private view', async ({ page }) => {
    await mockServices(page); let fail = true;
    await page.route('**/portal/api/registration-context/', route => { if (fail) { fail = false; return route.fulfill({ status: 503, json: { error: 'Fictional private overview trace.' } }); } return route.fallback(); });
    await page.goto('/portal/student/registration/'); const retry = page.getByRole('button', { name: 'Retry registration overview', exact: true });
    await expect(retry).toBeVisible(); await expect(planRegion(page)).toHaveCount(0); await retry.focus(); await page.keyboard.press('Enter');
    await expect(planPursuit(page)).toBeEnabled(); await expect(page.getByRole('button', { name: 'Add to schedule', exact: true })).toBeVisible();
    expect(await page.locator('#campus-main').innerText()).not.toContain('private overview trace');
});

for (const leaving of ['pagehide', 'hidden', 'detached']) test(`registration discovery ${leaving} clears private records and suppresses retained controls and pending choices`, async ({ page }) => {
    const pending = gate(); await mockServices(page); let reads = 0;
    await page.route('**/degree-programs/', async route => { reads++; await pending.pending; return route.fulfill({ json: { ...pursuitPage(route), items: [programChoice()], next_after: null } }); });
    await page.goto('/portal/student/registration/'); await page.getByRole('button', { name: 'Add to schedule', exact: true }).click();
    await page.locator('.student-registration-workspace').evaluate((root, leaving) => {
        window.retiredChoice = root.querySelector('select[id*="plan_student"]');
        window.retiredAdd = [...root.querySelectorAll('button')].find(button => button.textContent === 'Add to schedule');
        if (leaving === 'pagehide') dispatchEvent(new Event('pagehide')); else if (leaving === 'hidden') root.hidden = true; else root.remove();
    }, leaving);
    pending.release(); await page.waitForTimeout(100); await page.evaluate(() => { window.retiredAdd.click(); window.retiredChoice.dispatchEvent(new Event('change')); });
    expect(reads).toBe(1); expect(await page.locator('#campus-main').innerText()).not.toContain('MATH.101');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

for (const theme of ['campus-harbor', 'campus-quad', 'campus-horizon']) test(`registration discovery ${theme} recovers keyboard planning with doubled text and 320px reflow`, async ({ page }) => {
    await mockServices(page); let failed = false;
    await page.route('**/degree-programs/', route => { if (!failed) { failed = true; return route.fulfill({ status: 409, json: { error: 'Fictional temporary program failure.' } }); } return route.fulfill({ json: { ...pursuitPage(route), items: [programChoice()], next_after: null } }); });
    await page.setViewportSize({ width: 320, height: 950 }); await page.goto(`/portal/student/registration/?theme=${theme}`);
    const original = await page.locator('html').evaluate(element => parseFloat(getComputedStyle(element).fontSize)); await page.addStyleTag({ content: `html { font-size: ${original * 2}px !important; }` });
    await page.getByRole('button', { name: 'Add to schedule', exact: true }).click(); const retry = planRegion(page).getByRole('button', { name: 'Retry program choices', exact: true });
    await retry.focus(); await page.keyboard.press('Enter'); await expect(planPursuit(page)).toBeFocused(); await expect(planReview(page)).toBeEnabled();
    await accessible(page); expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await planPursuit(page).focus(); await page.screenshot({ path: `test-results/discovery-${theme}-320-double.png`, fullPage: true });
});

test('registration discovery rejects malformed owned enrollment context before requesting program or course sources', async ({ page }) => {
    await mockServices(page, { me: me => ({ ...me, students: [{ ...me.students[0], enrollments: [{ section_id: 'invalid', course_code: 'Private stale course', section_code: 'Private stale section', status: 'N' }] }] }) });
    let sources = 0;
    await page.route('**/degree-programs/', route => { sources++; return route.fulfill({ json: { ...pursuitPage(route), items: [], next_after: null } }); });
    await page.route('**/portal/api/courses/**', route => { sources++; return route.fulfill({ json: { items: [], next_after: null } }); });
    await page.goto('/portal/student/registration/'); await expect(page.getByRole('alert')).toContainText('Private registration details and your schedule draft have been cleared');
    expect(sources).toBe(0); expect(await page.locator('#campus-main').innerText()).not.toContain('Private stale');
    await expect(planRegion(page)).toHaveCount(0);
});


test('an exact course stays selected through continuation retry and a text search until explicitly cleared', async ({ page }) => {
    await mockServices(page);
    const target = id(80), cursor = id(70);
    const reads = [];
    let attempts = 0;
    await page.route('**/portal/api/courses/**', route => {
        const params = new URL(route.request().url()).searchParams;
        const query = { course: params.get('course'), term: params.get('term'), q: params.get('q'), after: params.get('after') };
        reads.push(query);
        if (!query.course) return route.fulfill({ json: { items: [{ ...resultCourse(84, 'MATH.101.EXTRA'), course_id: id(81) }], next_after: null } });
        if (query.after && ++attempts === 1) return route.fulfill({ status: 409, json: { error: 'Fictional continuation unavailable' } });
        const item = query.after ? resultCourse(69, 'MATH.101') : resultCourse(70, 'MATH.101');
        return route.fulfill({ json: { items: [{ ...item, course_id: target }], next_after: query.q || query.after ? null : cursor } });
    });
    await page.goto(`/portal/student/registration/?course=${target}&term=${term}`);
    const catalog = page.getByRole('region', { name: 'Find your next course', exact: true });
    await catalog.getByRole('button', { name: 'Add to schedule', exact: true }).click();
    await catalog.getByRole('button', { name: 'Show more sections', exact: true }).click();
    await catalog.getByRole('button', { name: 'Retry course search', exact: true }).press('Enter');
    await expect(catalog.locator('.campus-course-card')).toHaveCount(2);
    expect(reads[1]).toEqual({ course: target, term, q: '', after: cursor });
    expect(reads[2]).toEqual(reads[1]);
    await page.getByLabel('Course code or title', { exact: true }).fill('MATH.101');
    await findSections(page).click();
    await expect(catalog.locator('.campus-course-card')).toHaveCount(1);
    expect(reads.at(-1)).toEqual({ course: target, term, q: 'MATH.101', after: '' });
    await catalog.getByRole('button', { name: 'Show all courses', exact: true }).press('Enter');
    await expect(catalog).toContainText('MATH.101.EXTRA');
    expect(reads.at(-1)).toEqual({ course: null, term, q: 'MATH.101', after: '' });
    expect(new URL(page.url()).searchParams.has('course')).toBe(false);
    await expect(planRegion(page)).toContainText('1 of 10 sections selected');
});

test('a missing planned section can be inspected without dropping the draft or broadening the catalog search', async ({ page }) => {
    await mockServices(page);
    const reads = [];
    await page.route('**/portal/api/courses/**', route => {
        const params = new URL(route.request().url()).searchParams;
        reads.push({ section: params.get('section'), q: params.get('q') });
        return route.fulfill({ json: { items: params.get('section') ? [] : [course], next_after: null } });
    });
    await page.goto('/portal/student/registration/');
    const catalog = page.getByRole('region', { name: 'Find your next course', exact: true });
    await page.getByRole('button', { name: 'Add to schedule', exact: true }).click();
    const inspect = planRegion(page).getByRole('button', { name: `Inspect ${course.section_code} in catalog`, exact: true });
    await inspect.press('Enter');
    await expect(catalog.getByRole('heading', { name: 'This planned section is no longer listed.', exact: true })).toBeFocused();
    await expect(catalog.locator('article')).toHaveCount(0);
    await expect(planRegion(page)).toContainText('1 of 10 sections selected');
    await catalog.getByRole('button', { name: 'Back to planned schedule', exact: true }).press('Enter');
    await expect(inspect).toBeFocused();
    await expect(catalog.locator('article')).toHaveCount(1);
    expect(reads).toEqual([{ section: '', q: '' }, { section, q: '' }, { section: '', q: '' }]);
});

test('registration does not broaden an invalid course URL or render a result from another course', async ({ page }) => {
    await mockServices(page);
    let reads = 0;
    await page.route('**/portal/api/courses/**', route => {
        reads++;
        return route.fulfill({ json: { items: [{ ...course, course_id: id(81) }], next_after: null } });
    });
    await page.goto('/portal/student/registration/?course=invalid');
    const catalog = page.getByRole('region', { name: 'Find your next course', exact: true });
    await expect(catalog.getByRole('alert')).toContainText('This course link is invalid');
    expect(reads).toBe(0);
    await expect(catalog.locator('.campus-course-card')).toHaveCount(0);
    await page.goto(`/portal/student/registration/?course=${id(80).toLowerCase()}`);
    await expect(catalog.getByRole('alert')).toContainText('This course link is invalid');
    expect(reads).toBe(0);
    await page.goto(`/portal/student/registration/?course=${id(80)}`);
    await expect(catalog.getByRole('alert')).toContainText('Course results could not be verified');
    await expect(catalog.locator('.campus-course-card')).toHaveCount(0);
    await expect(planRegion(page)).toBeVisible();
    expect(reads).toBe(1);
});


test('a section coursework refresh clears private results if a response names another section', async ({ page }) => {
    await mockServices(page);
    let mismatch = false;
    await page.route(`**/portal/api/coursework/${section}/`, route => route.fulfill({ json: {
        section_id: mismatch ? id(91) : section, enrollment_id: id(85), section_code: '01', course_code: 'MATH.101',
        items: [{ ...scoreDefaults, title: 'Fictional private exercise', earned_hundredths: 800, possible_hundredths: 1000 }],
        summary: { ...summaryDefaults, mode: 'points', pending: 0, percent_hundredths: 8000, coverage_hundredths: 10000 },
    } }));
    await page.goto(`/portal/student/coursework/${section}/`);
    const content = page.locator('#campus-service-content');
    await expect(content.getByRole('table', { name: 'Your assignment scores', exact: true })).toContainText('Fictional private exercise');
    mismatch = true;
    await content.getByRole('button', { name: 'Refresh assignment scores', exact: true }).press('Enter');
    await expect(content.getByRole('alert')).toHaveText('Assignment scores are unavailable for this enrollment.');
    await expect(content).not.toContainText('Fictional private exercise');
    await expect(content.getByRole('button', { name: 'Refresh assignment scores', exact: true })).toHaveCount(0);
});

test('a delayed applicant contact read cannot restore a panel after access changes', async ({ page }) => {
    await mockServices(page);
    let reads = 0, release;
    const pending = new Promise(resolve => { release = resolve; });
    await page.route('**/portal/api/profile-update-requests/**', route => {
        expect(route.request().headers()['x-profile-person']).toBe(person);
        if (++reads > 1) return route.fulfill({ status: 403, json: {} });
        return route.fulfill({ json: { person_id: person, channel: 'owner', area: 'contact', finished: false,
            after: null, next_after: null, new_id: id(31), items: [{ id: id(30), owner_changed: false, area: 'contact', status: 'requested',
            instructions: 'Fictional contact request', version: 0, created_at: '2026-12-01T12:00:00Z' }] } });
    });
    const endpoint = '/portal/api/contact/' + person + '/';
    await page.route('**' + endpoint, async route => {
        await pending;
        await route.fulfill({ json: { person_id: person, contact: {
            preferred_name: 'Fictional', phone: '5550101000', address: '', mailing_managed: false, version: 0,
        } } });
    });
    await page.goto('/portal/apply/');
    const panel = page.getByRole('region', { name: 'Contact information requests', exact: true });
    await panel.getByRole('button', { name: 'Contact information requests', exact: true }).click();
    const started = page.waitForRequest('**' + endpoint);
    await panel.getByRole('button', { name: 'Open contact information', exact: true }).click();
    await started;
    await panel.getByRole('button', { name: 'Refresh requests', exact: true }).click();
    const denied = page.getByText('Your contact details have been cleared because access could not be verified.');
    await expect(denied).toBeFocused();
    const finished = page.waitForEvent('requestfinished', req => req.url().endsWith(endpoint));
    release();
    await finished;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(denied).toBeFocused();
    await expect(page.getByLabel('Phone number', { exact: true })).toHaveCount(0);
    await expect(page.getByText('Fictional contact request')).toHaveCount(0);
});

test('grade reader recovers startup independently and refuses another person on refresh', async ({ page }) => {
    let requests = 0, records = 0;
    const paths = [];
    page.on('request', request => paths.push(new URL(request.url()).pathname));
    await mockServices(page);
    await page.route('**/transcript/', route => { records++; return route.fulfill({ json: { items: transcript } }); });
    await page.route('**/portal/api/grade-context/', route => {
        requests++;
        if (requests === 1) return route.fulfill({ status: 503, json: { error: 'Private startup details' } });
        if (requests === 2) return route.fallback();
        expect(route.request().headers()['x-profile-person']).toBe(person);
        return route.fulfill({ json: { person_id: id(99), students: [], restrictions: [] } });
    });
    await page.goto('/portal/student/grades/');
    await page.getByRole('button', { name: 'Retry grade overview', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your unofficial academic record' })).toContainText('Algebra');
    await page.getByRole('button', { name: 'Refresh grades and coursework', exact: true }).click();
    await expect(page.locator('#campus-main')).toContainText('have been cleared');
    await expect(page.locator('#campus-main')).not.toContainText('Algebra');
    await expect(gradeButton(page)).toHaveCount(0);
    expect(paths).not.toContain('/portal/api/me/');
    expect(records).toBe(1);
    expect(requests).toBe(3);
});

for (const sectionName of ['progress', 'advising']) {
    test(sectionName + ' retries only student references and rejects duplicate links', async ({ page }) => {
        await mockServices(page);
        let reads = 0;
        const paths = [];
        page.on('request', request => paths.push(new URL(request.url()).pathname));
        await page.route('**/portal/api/student-links/', route => {
            if (++reads === 1) return route.fulfill({ status: 503, json: { error: 'Fictional private diagnostic' } });
            return route.fulfill({ json: { students: [{ id: student }, { id: student }] } });
        });
        await page.goto('/portal/student/' + sectionName + '/');
        const retry = page.getByRole('button', { name: 'Retry student records', exact: true });
        await retry.press('Enter');
        const status = page.locator('#campus-service-content [role="alert"]');
        await expect(status).toContainText('Private workflow details have been cleared');
        await expect(status).toBeFocused();
        await expect(retry).toBeHidden();
        expect(reads).toBe(2);
        expect(paths).not.toContain('/portal/api/me/');
        expect(paths).not.toContain('/portal/api/advising/');
        expect(paths.some(path => path.endsWith('/degree-programs/'))).toBe(false);
    });
}

test('campus updates retry the same older page, then clear an unavailable article and a changed owner', async ({ page }) => {
    await mockServices(page);
    const cursors = [];
    const post = n => ({ id: id(n), code: 'post-' + n, title: 'Fictional bulletin ' + n, excerpt: 'Fictional preview' });
    await page.route('**/portal/api/campus-news/**', route => {
        const url = new URL(route.request().url());
        const after = url.searchParams.get('after');
        if (after || !url.pathname.endsWith('campus-news/')) expect(route.request().headers()['x-profile-person']).toBe(person);
        if (url.pathname.endsWith('/post-1/')) return route.fulfill({ status: 404, json: { error: 'Private details' } });
        if (url.pathname.endsWith('/post-25/')) return route.fulfill({ json: { ...post(25), person_id: id(91),
            content_format: 'plain', content: 'Foreign body' } });
        cursors.push(after);
        if (cursors.length === 2) return route.fulfill({ status: 503, json: { error: 'Private details' } });
        return route.fulfill({ json: { person_id: person, next_after: after ? null : id(2),
            items: after ? [post(1)] : Array.from({ length: 24 }, (_, i) => post(25 - i)) } });
    });
    await page.goto('/portal/student/updates/');
    const scope = page.locator('#campus-service-content');
    await scope.getByRole('button', { name: 'Older campus updates' }).press('Enter');
    await expect(scope.getByRole('alert')).toBeFocused();
    await expect(scope.getByRole('button', { name: 'Read update' })).toHaveCount(24);
    await scope.getByRole('button', { name: 'Retry campus updates' }).press('Enter');
    expect(cursors[0]).toBeNull();
    await expect(scope.getByRole('heading', { name: post(1).title, exact: true })).toBeFocused();
    expect(cursors).toEqual([null, id(2), id(2)]);
    await scope.getByRole('button', { name: 'Read update' }).last().click();
    await expect(scope.getByRole('alert')).toContainText('no longer available');
    await expect(scope.getByRole('button', { name: 'Read update' })).toHaveCount(24);
    await scope.getByRole('button', { name: 'Read update' }).first().click();
    await expect(scope.getByRole('alert')).toContainText('have been cleared');
    await expect(scope).not.toContainText(/Fictional bulletin|Private details|Foreign body/);
    await expect(page.getByRole('dialog')).toHaveCount(0);
});

function courseworkPage(first, count = 100) {
    const enrollments = Array.from({ length: count }, (_, index) => ({
        id: id(first - index), section_id: id(first + 1000 - index), status: 'N',
        course_code: 'SEM.' + (first - index), section_code: 'CLASS.' + (first - index),
    }));
    return { enrollments, next_after: count === 100 ? enrollments.at(-1).id : null };
}

for (const problem of ['retry', 'stale', 'owner', 'withdrawn', 'student', 'boundary']) {
    test('older coursework verifies a protected page — ' + problem, async ({ page }) => {
        await mockServices(page, { me: me => ({ ...me, students: [{ ...me.students[0], ...courseworkPage(500) }] }) });
        let attempt = 0;
        await page.route('**/portal/api/coursework-choices/', route => {
            const { after } = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
            if (++attempt === 1 && problem === 'retry') return route.abort();
            if (problem === 'stale') return route.fulfill({ status: 409, json: {} });
            const data = after === id(401) ? courseworkPage(400) : after ? courseworkPage(300, 1) : courseworkPage(500);
            if (problem === 'withdrawn') data.enrollments[0].status = 'W';
            return route.fulfill({ json: { ...data, person_id: problem === 'owner' ? id(88) : person,
                student_id: problem === 'student' ? id(90) : student, after: problem === 'boundary' ? null : after } });
        });
        await page.goto('/portal/student/grades/');
        const press = name => page.getByRole('button', { name, exact: true }).press('Enter');
        await press('Older coursework');
        const alert = page.getByRole('alert');
        if (problem === 'retry') {
            await expect(alert.filter({ hasText: 'Could not load coursework' })).toBeFocused();
            for (const [label, first] of [['Older', 400], ['Older', 300], ['Newer', 400], ['Return to latest', 500]]) {
                await press(label + ' coursework');
                await expect(page.getByRole('button', { name: new RegExp('SEM.' + first + ' ') })).toBeVisible();
            }
        } else if (problem === 'stale') {
            await expect(alert.filter({ hasText: 'Your registrations changed' })).toBeFocused();
            await press('Refresh grades and coursework');
            await expect(page.getByRole('button', { name: 'Older coursework' })).toBeVisible();
        } else {
            await expect(alert.filter({ hasText: 'Private grade and coursework' })).toBeFocused();
            await expect(page.locator('body')).not.toContainText('SEM.');
        }
    });
}

for (const field of ['student_id', 'section_id', 'enrollment_id']) {
    test('the Grades dialog clears a score returned for a different ' + field, async ({ page }) => {
        await mockServices(page);
        await page.route('**/scores/', route => route.fulfill({ json: {
            ...scoreReply('Fictional unrelated assignment'), [field]: id(95),
        } }));
        await page.goto('/portal/student/grades/');
        await gradeButton(page).press('Enter');
        await expect(page.getByRole('dialog')).toContainText('Private grade and coursework details have been cleared');
        await expect(page.locator('body')).not.toContainText('Fictional unrelated assignment');
        await expect(gradeButton(page)).toHaveCount(0);
    });
}

test('registration refuses a score from a different attempt in the selected section', async ({ page }) => {
    await mockServices(page);
    await page.route('**/portal/api/coursework/*/', route => route.fulfill({ json: {
        ...scoreReply('Fictional unrelated assignment'), course_code: course.course_code,
        section_code: course.section_code, enrollment_id: id(96),
    } }));
    await page.goto('/portal/student/registration/');
    await gradeButton(page).press('Enter');
    await expect(page.getByRole('dialog')).toContainText('Assignment scores are unavailable for this enrollment.');
    await expect(page.locator('body')).not.toContainText('Fictional unrelated assignment');
});

test('public catalog keeps submitted filters across retries and ignores a late earlier search', async ({ page }) => {
    await mockServices(page);
    const old = gate(), reads = [];
    await page.route('**/portal/api/courses/**', async route => {
        const params = new URL(route.request().url()).searchParams;
        if (!params.get('q')) {
            await old.pending;
            return route.fulfill({ json: { items: [resultCourse(7, 'OLD.101')], next_after: null } });
        }
        reads.push(Object.fromEntries(params));
        if (reads.length === 2) return route.fulfill({ status: 503, json: { error: 'Fictional diagnostics' } });
        return route.fulfill({ json: params.get('after')
            ? { items: [resultCourse(6, 'MATH.102')], next_after: null }
            : { items: [resultCourse()], next_after: id(5) } });
    });
    const initial = page.waitForRequest('**/portal/api/courses/**');
    await page.goto('/portal/courses/?guest=1&term=' + term);
    await initial;
    await page.locator('#campus-course-query').fill('MATH');
    await page.getByRole('button', { name: 'Find courses' }).click();
    await expect(page.locator('#campus-course-results')).toContainText('MATH.101');
    await page.locator('#campus-course-query').fill('Draft');
    await page.locator('#campus-term').selectOption('');
    await page.locator('#campus-course-more').click();
    await page.getByRole('button', { name: 'Retry course search' }).press('Enter');
    await expect(page.locator('#campus-course-results')).toContainText('MATH.102');
    const finished = page.waitForResponse('**/portal/api/courses/**');
    old.release();
    await (await finished).finished();
    await expect(page.locator('#campus-course-results article')).toHaveCount(2);
    await expect(page.locator('#campus-course-results')).not.toContainText('OLD.101');
    expect(reads).toEqual([{ term, q: 'MATH', section: '', after: '' },
        ...Array(2).fill({ term, q: 'MATH', section: '', after: id(5) })]);
});

test('public catalog requires a deliberate replacement for an unavailable term and rejects unrelated rows', async ({ page }) => {
    await mockServices(page);
    let reads = 0;
    await page.route('**/portal/api/courses/**', route => {
        reads++;
        return route.fulfill({ json: { items: [{ ...course, term_id: id(9) }], next_after: null } });
    });
    await page.goto('/portal/courses/?guest=1&term=unknown');
    await expect(page.locator('#campus-course-count')).toContainText('The linked term is unavailable');
    expect(reads).toBe(0);
    await page.locator('#campus-term').selectOption(term);
    await page.getByRole('button', { name: 'Find courses' }).click();
    await expect(page.locator('#campus-course-count')).toContainText('could not be verified');
    await expect(page.locator('#campus-course-results article')).toHaveCount(0);
    expect(new URL(page.url()).searchParams.get('term')).toBe(term);
});
