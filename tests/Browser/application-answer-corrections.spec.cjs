const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
const questions = [
    { key: 'statement', label: 'Statement', type: 'textarea', help: '', required: true, options: [], show_when: null },
    { key: 'country', label: 'Country', type: 'select', help: '', required: false, options: ['Canada', 'Mexico'], show_when: null },
    { key: 'dependents', label: 'Dependents', type: 'number', help: '', required: false, options: [], show_when: null },
];
const answers = { statement: 'Fictional original private statement.', country: 'Canada', dependents: 1 };
const open = (overrides = {}) => ({ id: id(40), field: 'country', status: 'requested', version: 0, original: 'Canada',
    proposed: 'Mexico', reason: 'Fictional <img src=x onerror=alert(1)> reason.', created_at: '2026-12-29T10:00:00Z',
    resolved_at: null, final_value: null, reply: null, application_changed: false, owner_changed: false, ...overrides });

async function fixture(page, { staff = false, items = [], canDecide = true, retry = false } = {}) {
    const errors = [], writes = []; let saved = items, attempts = 0, revision = 0;
    page.on('pageerror', error => errors.push(error.message));
    await page.route(/\/(?:sis|portal\/api)\//, async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const raw = req.postData(), body = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        const read = path.startsWith('/sis/ui/data/') || path === '/portal/api/service-fees/page/';
        if (body && !read) writes.push({ path, body });
        let json = {};
        if (path.includes('/answer-corrections/')) {
            if (req.method() === 'GET') {
                const finished = url.searchParams.get('finished') === '1';
                json = { application_id: id(1), application_revision: revision, application_status: 'submitted',
                    channel: staff ? 'staff' : 'owner', finished, questions, answers,
                    open_fields: saved.filter(item => item.status === 'requested').map(item => item.field),
                    can_request: !staff, can_decide: staff && canDecide, unavailable: null,
                    items: saved.filter(item => (item.status !== 'requested') === finished), next_after: null, new_id: id(41) };
            } else {
                if (retry && ++attempts === 1) return route.fulfill({ status: 503, json: { message: 'Fictional lost response.' } });
                if (path.endsWith('/request/')) saved = [open({ id: body.request_id, field: body.field, proposed: body.value,
                    original: answers[body.field] ?? null, reason: body.reason })];
                else {
                    const status = { 'approve': 'approved', 'decline': 'declined', 'cancel': 'cancelled' }[path.split('/').at(-2)];
                    saved = saved.map(item => item.id === body.request_id ? { ...item, status, version: 1, reply: body.reason,
                        final_value: status === 'approved' ? body.value : null, resolved_at: '2026-12-29T10:05:00Z' } : item);
                    if (status === 'approved') revision++;
                }
                const accepted = saved.find(item => item.id === body.request_id);
                json = { id: accepted.id, status: accepted.status, version: accepted.version, application_id: id(1), field: accepted.field };
            }
        } else if (path.includes('/change-requests/')) json = { application_id: id(1), channel: staff ? 'staff' : 'owner',
            finished: false, replies_only: false, after: null, items: [], next_after: null, new_id: id(11),
            application_revision: revision, application_status: 'submitted',
            requestable_areas: staff ? [] : ['program', 'entry_term', 'checklist', 'documents', 'answers'],
            areas: ['program', 'entry_term', 'checklist', 'documents', 'answers'] };
        else if (path === '/portal/api/service-fees/page/') json = { purpose: 'application', items: [], next_after: null, person_id: id(2), after: null };
        else if (path === '/sis/ui/metrics/') json = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/')) json = { items: path.includes('/applications/')
            ? [{ id: id(1), given_name: 'Fictional', family_name: 'Applicant', status: 'submitted' }] : [], next_after: null };
        else if (path === `/sis/applications/${id(1)}/review/`) json = {
            application: { id: { value: id(1) }, status: 'submitted' },
            person: { id: { value: id(2) }, givenName: 'Fictional', familyName: 'Applicant', institutionalId: { value: 'F-123' } },
            labels: { program_code: 'SCI-UG', program_title: 'Fictional program', term_code: '2027/FA' }, submission: { id: id(30) },
        };
        else if (path.endsWith('/answers/')) json = {
            application_id: id(1), submission_id: id(30),
            form: { name: 'Fictional retained application', fields: questions, layout: [] },
            answers: revision ? { ...answers, country: 'Mexico' } : answers, versions: [], submitted_term_code: '2027/FA',
            application_status: 'submitted', can_revise: false, can_request: false, request_pending: false, request: null,
        };
        else if (path === '/portal/api/me/' || path === '/portal/api/applications/') json = {
            person: { id: id(2) }, person_id: id(2), applications: [], students: [], contact: {}, accounts: [], news: [],
            items: [{ id: id(1), person_id: id(2), program_id: id(3), entry_term_id: id(4), submission_id: id(30), program_code: 'SCI-UG',
                program_title: 'Fictional program', term_code: '27/FA', status: 'submitted' }],
        };
        else if (path.startsWith('/portal/api/profile-update-requests/')) json = { items: [], next_after: null, areas: {} };
        else if (path === '/portal/api/education/') json = { entries: [], version: 0 };
        else if (path === '/portal/api/admissions-updates/') json = { items: [], unread_count: 0, next: null, include_read: false, after: null };
        else if (path.endsWith('/next-steps/')) json = { application_id: id(1), program_id: id(3), entry_term_id: id(4),
            application_status: 'submitted', office: 'Admissions', next_step: 'Wait for a decision.', items: [] };
        else if (path.endsWith('/program/')) json = { application_id: id(1), person_id: id(2), version: revision,
            current: { id: id(3), code: 'SCI-UG', title: 'Fictional program' }, status: 'submitted',
            program_form: false, answers_pending: false, withdrawal_pending: false };
        else if (path.endsWith('/entry/')) json = { application_id: id(1), person_id: id(2), version: revision,
            application_status: 'submitted', status: 'submitted',
            person: { given_name: 'Fictional', family_name: 'Applicant', institutional_id: 'F-123' },
            current: { id: id(8), code: '27/FA', name: 'Fictional fall', starts_on: '2027-08-15', ends_on: '2027-12-15', year_code: null },
            approved: null, needs_review: false, answers_pending: false, withdrawal_pending: false };
        await route.fulfill({ json, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto(staff ? '/admin/' : '/portal/apply/');
    if (staff) {
        await page.locator('.workspace-nav-link[data-workspace="applications"]').click();
        await page.getByRole('button', { name: 'Fictional Applicant', exact: true }).click();
        await expect(page.locator('#drawer-body')).toContainText('Fictional original private statement.');
    } else {
        await page.getByRole('button', { name: /^Application correction requests/ }).click();
        const panel = page.getByRole('region', { name: 'Application correction requests', exact: true });
        await panel.getByLabel('What needs attention?').selectOption('answers');
        await panel.getByRole('button', { name: 'Check my submitted answers' }).press('Enter');
        await expect(page.locator('.campus-application-answers')).toContainText('Fictional original private statement.');
    }
    const toggle = page.getByRole('button', { name: 'Answer correction requests', exact: true });
    expect(writes).toEqual([]);
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    const region = page.locator(`#${await toggle.getAttribute('aria-controls')}`);
    await expect(region.getByRole('button', { name: 'Refresh requests', exact: true })).toBeEnabled();
    return { errors, writes, region };
}

test('an applicant asks to correct one answer with the question\'s own input and can retry exactly', async ({ page }) => {
    const f = await fixture(page, { retry: true });
    await f.region.getByLabel('Question', { exact: true }).selectOption('dependents');
    await expect(f.region).toContainText('Recorded answer: 1');
    const value = f.region.getByLabel('Dependents');
    await value.fill('3');
    await f.region.getByLabel('Why should this answer change?').fill('I miscounted my fictional dependents.');
    await f.region.getByRole('button', { name: 'Send correction request', exact: true }).click();
    await expect(f.region.locator('xpath=..')).toContainText('We could not confirm whether this was saved.');
    await f.region.getByRole('button', { name: 'Try again', exact: true }).click();
    await expect(f.region).toContainText('Waiting for admissions');
    await expect(f.region.getByLabel('Question', { exact: true }).locator('option[value="dependents"]')).toBeDisabled();
    expect(f.writes).toHaveLength(2);
    expect(f.writes[0]).toEqual(f.writes[1]);
    expect(f.writes[0].body).toEqual({ request_id: id(41), field: 'dependents', value: 3,
        reason: 'I miscounted my fictional dependents.', application_revision: 0 });
    expect(f.errors).toEqual([]);
});

test('staff approve a correction with an edited final answer, and the answers reload', async ({ page }) => {
    const f = await fixture(page, { staff: true, items: [open()] });
    await expect(f.region).toContainText('Fictional <img src=x onerror=alert(1)> reason.');
    await expect(f.region.locator('img')).toHaveCount(0);
    await f.region.getByRole('button', { name: 'Approve correction', exact: true }).click();
    await expect(f.region.getByLabel('Country')).toHaveValue('Mexico');
    await f.region.getByLabel('Reply to the applicant (kept with the corrected answer)').fill('Checked against the fictional passport.');
    await f.region.getByRole('button', { name: 'Record corrected answer', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('No open answer correction requests.');
    await expect(page.getByRole('button', { name: 'Answer correction requests', exact: true })).toHaveAttribute('aria-expanded', 'true');
    await expect(page.locator('#drawer-body')).toContainText('The corrected answer was recorded.');
    await expect(page.locator('#drawer-body .application-answer-review')).toContainText('Mexico');
    expect(f.writes.map(write => write.path.split('/').slice(-3).join('/'))).toEqual(['answer-corrections/approve/']);
    expect(f.writes[0].body).toEqual({ request_id: id(40), version: 0, application_revision: 0,
        reason: 'Checked against the fictional passport.', value: 'Mexico', operation_id: id(41) });
    expect(f.errors).toEqual([]);
});

test('admissions readers without the amendment duty can only decline with a reply', async ({ page }) => {
    const f = await fixture(page, { staff: true, items: [open()], canDecide: false });
    await expect(f.region.getByRole('button', { name: 'Approve correction', exact: true })).toHaveCount(0);
    await expect(f.region).toContainText('Approving needs the admissions amendment duty.');
    await f.region.getByRole('button', { name: 'Decline', exact: true }).click();
    await f.region.getByLabel('Reply to the applicant', { exact: true }).fill('Your original answer stands.');
    await f.region.getByRole('button', { name: 'Decline this request', exact: true }).click();
    await f.region.getByRole('button', { name: 'Closed requests', exact: true }).click();
    await expect(f.region).toContainText('Declined');
    await expect(f.region).toContainText('Your original answer stands.');
    expect(f.writes.map(write => write.path.split('/').slice(-2).join('/'))).toEqual(['decline/']);
    expect(f.errors).toEqual([]);
});

for (const staff of [false, true]) test(`${staff ? 'staff' : 'applicant'} answer corrections reflow at 320px and pass axe`, async ({ page }) => {
    const f = await fixture(page, { staff, items: staff ? [open()] : [] });
    await page.setViewportSize({ width: 320, height: 850 });
    if (!staff) await f.region.getByLabel('Question', { exact: true }).selectOption('statement');
    else await f.region.getByRole('button', { name: 'Approve correction', exact: true }).click();
    await expect(f.region.locator('textarea').first()).toBeVisible();
    expect(await f.region.evaluate(el => [...el.querySelectorAll('*')]
        .filter(child => child.getBoundingClientRect().right > el.getBoundingClientRect().right + 1)
        .map(child => child.tagName))).toEqual([]);
    expect((await new AxeBuilder({ page }).include(staff ? '#record-drawer' : 'main').analyze()).violations).toEqual([]);
    expect(f.errors).toEqual([]);
});
