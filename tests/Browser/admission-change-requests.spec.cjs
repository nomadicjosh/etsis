const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { workspaceTool } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
const pending = (area = 'program') => ({ id: id(10), area, status: 'requested', version: 0,
    message: 'Fictional <img src=x onerror=alert(1)> request.', resolution: null,
    created_at: '2026-11-24T10:00:00Z', resolved_at: null, application_changed: false, owner_changed: false });
async function fixture(page, { staff = false, items = [], retry = false, denied = false, area = 'program', theme = '', updates = false, form = false } = {}) {
    const errors = [], writes = [], reads = []; let attempts = 0, revision = 0, saved = items, current = 'SCI-UG';
    let answerRequest = false;
    page.on('pageerror', error => errors.push(error.message));
    await page.route(/\/(?:sis|portal\/api)\//, async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const raw = req.postData(), body = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        const read = path.startsWith('/sis/ui/data/') || path === '/portal/api/service-fees/page/';
        if (body && !read) writes.push({ path, body }); else reads.push(path + url.search);
        let json = {};
        if (path.includes('/change-requests/')) {
            if (req.method() === 'GET') json = { application_id: path.split('/applications/')[1].split('/')[0],
                channel: staff ? 'staff' : 'owner', finished: url.searchParams.get('finished') === '1',
                replies_only: url.searchParams.get('replies_only') === '1',
                after: url.searchParams.get('after'), items: saved.filter(item => url.searchParams.get('replies_only') === '1'
                    ? item.status === 'closed' : (item.status !== 'requested') === (url.searchParams.get('finished') === '1')),
                next_after: null, new_id: id(11), application_revision: revision, application_status: 'submitted',
                requestable_areas: staff ? [] : ['program', 'entry_term', 'checklist', 'documents', ...(form ? ['answers'] : [])]
                    .filter(area => !saved.some(item => item.area === area && item.status === 'requested')),
                areas: form ? ['program', 'entry_term', 'checklist', 'documents', 'answers'] : ['program', 'entry_term', 'checklist', 'documents'] };
            else {
                if (denied) return route.fulfill({ status: 403, json: { message: 'Fictional access loss.' } });
                if (path.endsWith('/request/')) saved = [{ ...pending(body.area), id: body.request_id, message: body.message }];
                else saved = saved.map(item => item.id === body.request_id ? { ...item, status: path.endsWith('/cancel/') ? 'cancelled' : 'closed',
                    version: 1, resolution: body.message, resolved_at: '2026-11-24T10:01:00Z' } : item);
                if (retry && ++attempts === 1) return route.fulfill({ status: 503, json: { message: 'Fictional lost response.' } });
                const accepted = saved.find(item => item.id === body.request_id);
                json = { id: body.request_id, status: accepted.status, version: accepted.version, area: accepted.area,
                    application_id: id(1), application_revision: body.application_revision };
            }
        } else if (path === '/portal/api/service-fees/page/') json = { purpose: 'application', items: [], next_after: null, person_id: id(2), after: null };
        else if (path === '/sis/ui/metrics/') json = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/')) json = { items: path.includes('/applications/')
            ? [{ id: id(1), given_name: 'Fictional', family_name: 'Applicant', status: 'submitted' }] : [], next_after: null };
        else if (path === `/sis/applications/${id(1)}/review/`) json = {
            application: { id: { value: id(1) }, status: 'submitted' },
            person: { id: { value: id(2) }, givenName: 'Fictional', familyName: 'Applicant', institutionalId: { value: 'F-123' } },
            labels: { program_code: current, program_title: 'Fictional program', term_code: '2027/FA' },
            submission: form ? { id: id(30) } : null,
        };
        else if (path.endsWith('/answers/review/')) json = { instructions: body.instructions, review_token: 'fictional-answer-review' };
        else if (path.endsWith('/answers/commit/')) { answerRequest = true; json = { status: 'requested' }; }
        else if (path.endsWith('/answers/')) json = {
            application_id: id(1), submission_id: id(30),
            form: { name: 'Fictional retained application', fields: [{ key: 'statement', label: 'Statement', type: 'textarea' }], layout: [] },
            answers: { statement: 'Fictional original private statement.' }, versions: [], submitted_term_code: '2027/FA',
            application_status: 'submitted', can_revise: false, can_request: !answerRequest, request_pending: answerRequest,
            request: answerRequest ? { id: id(31), instructions: 'Please clarify the fictional statement.' } : null,
        };
        else if (path === '/portal/api/me/' || path === '/portal/api/applications/') json = {
            person: { id: id(2) }, person_id: id(2), applications: [], students: [], contact: {}, accounts: [], news: [],
            items: [{ id: id(1), person_id: id(2), program_id: id(3), entry_term_id: id(4), submission_id: form ? id(30) : null, program_code: 'SCI-UG', program_title: 'Fictional program', term_code: '27/FA', status: 'submitted' }],
        };
        else if (path.startsWith('/portal/api/profile-update-requests/')) json = { items: [], next_after: null, areas: {} };
        else if (path === '/portal/api/education/') json = { entries: [], version: 0 };
        else if (path === '/portal/api/admissions-updates/') json = { items: [{ id: id(20), application_id: id(1),
            revision: 1, unread: true, program_id: id(3), entry_term_id: id(4), program_code: 'SCI-UG', program_title: 'Fictional program', term_code: '27/FA',
            updated_at: '2026-11-24T10:01:00.000000Z' }], unread_count: 1, next: null };
        else if (path.endsWith('/read/')) json = { id: id(20), application_id: id(1), revision: 1, unread: false };
        else if (path.endsWith('/next-steps/')) json = { application_id: path.split('/applications/')[1].split('/')[0],
            program_id: id(3), entry_term_id: id(4),
            ...(saved.some(item => item.status === 'requested') ? { correction_pending: true } : {}),
            ...(saved.some(item => item.status === 'closed') ? { correction_replied: true } : {}),
            application_status: 'submitted', office: 'Admissions', next_step: 'Review the correction reply.', items: [] };
        else if (path.endsWith('/program/choices/')) json = {
            application_id: id(1), version: revision, program_id: id(3), search: url.searchParams.get('search'),
            after: url.searchParams.get('after'),
            items: [{ id: id(4), code: 'ARTS-UG', title: 'Fictional Arts', form_path: 'correction' }], next: null,
        };
        else if (path.endsWith('/program/review/')) json = { person: { given_name: 'Fictional', family_name: 'Applicant', institutional_id: 'F-123' },
            application_id: id(1), person_id: id(2), version: revision, decision_id: id(12),
            before: { id: id(3), code: current, title: 'Fictional program' },
            after: { id: id(4), code: 'ARTS-UG', title: 'Fictional Arts' }, review_token: 'fictional-program-review' };
        else if (path.endsWith('/program/commit/')) {
            revision++;
            current = 'ARTS-UG';
            saved = saved.map(item => ({ ...item, application_changed: true }));
            json = { application_id: id(1), version: revision, decision_id: id(12), kind: 'program_correction', status: 'submitted',
                before: { id: id(3) }, after: { id: id(4) } };
        }
        else if (path.endsWith('/program/')) json = {
            application_id: id(1), person_id: id(2), version: revision,
            current: { id: current === 'ARTS-UG' ? id(4) : id(3), code: current, title: 'Fictional program' }, status: 'submitted',
            program_form: false, answers_pending: false, withdrawal_pending: false };
        else if (path.endsWith('/entry/')) json = { application_id: id(1), person_id: id(2), version: revision,
            application_status: 'submitted', status: 'submitted',
            person: { given_name: 'Fictional', family_name: 'Applicant', institutional_id: 'F-123' },
            current: { id: id(8), code: '27/FA', name: 'Fictional fall', starts_on: '2027-08-15', ends_on: '2027-12-15', year_code: null },
            approved: null, needs_review: false, answers_pending: false, withdrawal_pending: false };
        if (path === '/portal/api/admissions-updates/') {
            const query = new URL(route.request().url()).searchParams;
            const at = query.get('after_at');
            json = { include_read: query.get('include_read') === '1',
                after: at ? { at, id: query.get('after') } : null, ...json };
        }
        await route.fulfill({ json, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto(staff ? '/admin/' : `/portal/apply/${theme ? '?theme=' + theme : ''}`);
    if (staff) {
        await page.locator('.workspace-nav-link[data-workspace="applications"]').click();
        await page.getByRole('button', { name: 'Fictional Applicant', exact: true }).click();
    }
    if (updates) {
        await page.goto('/portal/admissions-updates/');
        await page.getByRole('button', { name: 'Read update', exact: true }).click();
    }
    const toggle = page.getByRole('button', { name: /^Application correction requests/ });
    await expect(toggle).toBeVisible();
    expect(reads.some(path => path.includes('/change-requests/'))).toBe(false);
    await toggle.click();
    const panel = page.getByRole('region', { name: 'Application correction requests', exact: true });
    await expect(panel.getByRole('button', { name: 'Refresh requests', exact: true })).toBeEnabled();
    return { errors, writes, reads, panel, area };
}
for (const problem of ['application', 'account', 'reference', 'area', 'time', 'channel', 'older status']) {
    test('follow-up lookup clears an unrelated ' + problem + ' before displaying private messages', async ({ page }) => {
        const { panel, errors } = await fixture(page);
        const item = pending();
        const receipt = { application_id: id(1), request_id: item.id, area: item.area, status: item.status, at: item.created_at };
        const current = problem === 'older status' ? { status: 'closed', version: 1 } : { status: item.status, version: item.version };
        await page.route('**/change-requests/receipts/', route => route.fulfill({ json: { items: [receipt], current } }));
        const thread = { application_id: id(1), channel: 'owner', item };
        if (problem === 'application') thread.application_id = id(9);
        if (problem === 'channel') thread.channel = 'staff';
        if (problem === 'account') item.owner_changed = true;
        if (problem === 'reference') item.id = id(8);
        if (problem === 'area') item.area = 'documents';
        if (problem === 'time') item.created_at = '2026-10-01T12:00:00Z';
        await page.route('**/change-requests/thread/', route => route.fulfill({ json: thread }));
        await panel.locator('summary').press('Enter');
        const input = panel.getByRole('textbox', { name: 'Follow-up reference' });
        await input.fill(receipt.request_id);
        await input.press('Enter');
        await panel.getByRole('button', { name: 'Read this follow-up' }).press('Enter');
        await expect(panel.getByText(/These requests are no longer available/)).toBeFocused();
        await expect(panel).not.toContainText('Fictional');
        await expect(panel.locator('textarea, input')).toHaveCount(0);
        expect(errors).toEqual([]);
    });
}

test('owner sends, retries exactly, cancels and reads a safely rendered reply without changing application facts', async ({ page }) => {
    const f = await fixture(page, { retry: true });
    await f.panel.getByLabel('Describe the correction you would like').fill('Fictional <script>private request</script>.');
    await f.panel.getByRole('button', { name: 'Send request', exact: true }).click();
    await expect(f.panel).toContainText('captured action and draft are still here');
    await f.panel.getByRole('button', { name: 'Retry captured action', exact: true }).click();
    await expect(f.panel).toContainText('Fictional <script>private request</script>.');
    expect(f.writes[0]).toEqual(f.writes[1]);
    await expect(f.panel.locator('script')).toHaveCount(0);
    await f.panel.getByRole('button', { name: 'Cancel request', exact: true }).click();
    await f.panel.getByRole('button', { name: 'Closed requests', exact: true }).click();
    await expect(f.panel).toContainText('Cancelled by applicant');
    expect(f.writes.every(write => write.path.includes('/change-requests/'))).toBe(true);
    expect(await page.evaluate(() => JSON.stringify({ ...localStorage, ...sessionStorage }))).not.toContain('private request');
    expect(f.errors).toEqual([]);
});
test('staff preserves a reply through the real program correction editor and closes using the fresh application revision', async ({ page }) => {
    const f = await fixture(page, { staff: true, items: [pending()] });
    await f.panel.getByLabel('Reply visible to the applicant').fill('Fictional reply draft retained.');
    await f.panel.getByRole('button', { name: 'Review program correction', exact: true }).click();
    await page.getByRole('button', { name: 'Find programs', exact: true }).click();
    await page.getByLabel('ARTS-UG · Fictional Arts', { exact: true }).check();
    await page.getByLabel('Reason for program correction', { exact: true }).fill('Reviewed fictional request.');
    await page.getByRole('button', { name: 'Review program correction', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm program correction', exact: true }).click();
    await expect(f.panel.getByLabel('Reply visible to the applicant')).toHaveValue('Fictional reply draft retained.');
    await expect(f.panel).toContainText('application has changed');
    await f.panel.getByRole('button', { name: 'Reply and close follow-up', exact: true }).click();
    const closed = f.writes.find(write => write.path.endsWith('/close/'));
    expect(closed.body.application_revision).toBe(1);
    await f.panel.getByRole('button', { name: 'Closed requests', exact: true }).click();
    await expect(f.panel).toContainText('Fictional reply draft retained.');
    expect(f.errors).toEqual([]);
});
test('only a verified form application offers an owner submitted-answer follow-up', async ({ page }) => {
    const f = await fixture(page, { form: true, retry: true });
    await f.panel.getByLabel('What needs attention?').selectOption('answers');
    const message = f.panel.getByLabel('Describe the correction you would like');
    await message.fill('Please reopen my fictional statement.');
    const shortcut = f.panel.getByRole('button', { name: 'Check my submitted answers' });
    await shortcut.press('Enter');
    await expect(page.locator('.campus-application-answers')).toContainText('Fictional original private statement.');
    await shortcut.press('Enter');
    await expect(page.locator('.campus-application-answers h3').first()).toBeFocused();
    await page.getByRole('button', { name: 'Close answers' }).press('Enter');
    await expect(shortcut).toBeFocused();
    await expect(message).toHaveValue('Please reopen my fictional statement.');
    await f.panel.getByRole('button', { name: 'Send request', exact: true }).click();
    await f.panel.getByRole('button', { name: 'Retry captured action', exact: true }).click();
    await expect(f.panel).toContainText('Submitted answers');
    await expect(f.panel).toContainText('does not reopen the form or pause admissions decisions');
    expect(f.writes[0]).toEqual(f.writes[1]);
    expect(f.writes.every(write => write.path.includes('/change-requests/'))).toBe(true);
    expect(f.writes[0].body.area).toBe('answers');
    expect(f.errors).toEqual([]);
});
test('direct application hides the submitted-answer follow-up choice', async ({ page }) => {
    const f = await fixture(page);
    await expect(f.panel.getByLabel('What needs attention?').locator('option')).toHaveText(['Planned program', 'Entry term', 'Application checklist', 'Application documents']);
    expect(f.errors).toEqual([]);
});
test('staff reviews existing answers and independently reopens them while keeping the follow-up reply', async ({ page }) => {
    const f = await fixture(page, { staff: true, form: true, items: [pending('answers')] });
    const reply = f.panel.getByLabel('Reply visible to the applicant');
    await reply.fill('Fictional reply retained through answer review.');
    await f.panel.getByRole('button', { name: 'Review application answers', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Application answers', exact: true })).toBeFocused();
    await expect(page.locator('#drawer-body')).toContainText('Fictional original private statement.');
    expect(f.writes).toHaveLength(0);
    await page.getByRole('button', { name: 'Request corrections', exact: true }).click();
    await page.getByLabel('Instructions for the applicant', { exact: true }).fill('Please clarify the fictional statement.');
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    await page.getByRole('button', { name: 'Send request', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Corrections requested', exact: true })).toBeVisible();
    await expect(reply).toHaveValue('Fictional reply retained through answer review.');
    await expect(f.panel).toContainText('Awaiting admissions review');
    await f.panel.getByRole('button', { name: 'Reply and close follow-up', exact: true }).click();
    expect(f.writes.map(write => write.path.split('/').slice(-3).join('/'))).toEqual([
        'answers/review/', 'answers/commit/', 'change-requests/close/',
    ]);
    expect(f.errors).toEqual([]);
});
for (const phase of ['read', 'review', 'commit']) test(`answer ${phase} access loss clears retained answers and edits`, async ({ page }) => {
    const f = await fixture(page, { staff: true, form: true, items: [pending('answers')] });
    await expect(page.locator('#drawer-body')).toContainText('Fictional original private statement.');
    if (phase === 'read') {
        await page.route('**/answers/', route => route.fulfill({ status: 404, json: { message: 'Fictional unavailable application.' } }));
        await page.getByRole('button', { name: 'Application answers', exact: true }).click();
    } else {
        await page.getByRole('button', { name: 'Request corrections', exact: true }).click();
        await page.getByLabel('Instructions for the applicant', { exact: true }).fill('Fictional private answer instructions.');
        if (phase === 'review') await page.route('**/answers/review/', route => route.fulfill({ status: 403, json: { message: 'Fictional access loss.' } }));
        await page.getByRole('button', { name: 'Review changes', exact: true }).click();
        if (phase === 'commit') {
            await page.route('**/answers/commit/', route => route.fulfill({ status: 401, json: { message: 'Fictional session loss.' } }));
            await page.getByRole('button', { name: 'Send request', exact: true }).click();
        }
    }
    if (phase === 'commit') {
        await expect(page).toHaveURL(/\/login\//);
        await expect(page.locator('body')).not.toContainText('Fictional original private statement.');
        await expect(page.locator('body')).not.toContainText('Fictional private answer instructions.');
        expect(f.errors).toEqual([]); return;
    }
    if (phase === 'read') {
        const drawer = page.locator('#drawer-body');
        await expect(drawer.getByRole('alert').filter({ hasText: 'Private workflow details have been cleared' })).toBeFocused();
        await expect(drawer).not.toContainText('Fictional original private statement.');
        await expect(drawer.locator('textarea')).toHaveCount(0);
        await expect(f.panel).toHaveCount(0);
        await expect(drawer.getByRole('button', { name: 'Application answers', exact: true })).toHaveCount(0);
        expect(f.errors).toEqual([]);
        return;
    }
    await expect(page.locator('#drawer-body')).toContainText('These application answers are no longer available');
    await expect(page.getByRole('status').filter({ hasText: 'These application answers are no longer available' })).toBeFocused();
    await expect(page.locator('#drawer-body')).not.toContainText('Fictional original private statement.');
    await expect(page.locator('#drawer-body')).not.toContainText('Fictional private answer instructions.');
    await expect(page.getByRole('button', { name: 'Application answers', exact: true })).toBeDisabled();
    await f.panel.getByRole('button', { name: 'Review application answers', exact: true }).click();
    await expect(page.getByRole('status').filter({ hasText: 'These application answers are no longer available' })).toBeFocused();
    expect(f.errors).toEqual([]);
});
test('denied write clears private captured action and drafts', async ({ page }) => {
    const f = await fixture(page, { denied: true });
    await f.panel.getByLabel('Describe the correction you would like').fill('Fictional sensitive draft.');
    await f.panel.getByRole('button', { name: 'Send request', exact: true }).click();
    await expect(f.panel).toContainText('no longer available');
    await expect(f.panel.locator('textarea')).toHaveCount(0);
    await expect(f.panel).not.toContainText('Fictional sensitive draft.');
    expect(f.errors).toEqual([]);
});
test('unavailable request refresh clears previous private requests and the unsent reply', async ({ page }) => {
    const f = await fixture(page, { staff: true, items: [pending('answers')], form: true });
    await f.panel.getByLabel('Reply visible to the applicant').fill('Fictional private reply draft.');
    await page.route('**/change-requests/?*', route => route.fulfill({ status: 404, json: { message: 'Fictional unavailable application.' } }));
    await f.panel.getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await expect(f.panel).toContainText('no longer available');
    await expect(f.panel.locator('textarea')).toHaveCount(0);
    await expect(f.panel).not.toContainText('Fictional <img');
    await expect(f.panel).not.toContainText('Fictional private reply draft.');
    expect(f.errors).toEqual([]);
});
test('an accepted action with a failed refresh waits for fresh state before another write', async ({ page }) => {
    const f = await fixture(page); let fail = true;
    await page.route('**/change-requests/?*', route => fail
        ? route.fulfill({ status: 503, json: { message: 'Fictional read outage.' } }) : route.fallback());
    await f.panel.getByLabel('Describe the correction you would like').fill('Fictional accepted request.');
    await f.panel.getByRole('button', { name: 'Send request', exact: true }).click();
    await expect(f.panel).toContainText('follow-up was saved');
    await expect(f.panel).toContainText('could not be refreshed');
    await expect(f.panel.getByRole('button', { name: 'Send request', exact: true })).toBeDisabled();
    fail = false; await f.panel.getByRole('button', { name: 'Retry captured action', exact: true }).click();
    await expect(f.panel).toContainText('Awaiting admissions review');
    expect(f.writes.filter(write => write.path.includes('/change-requests/'))).toHaveLength(2);
    expect(f.writes[1]).toEqual(f.writes[0]);
    expect(f.errors).toEqual([]);
});
test('entry-term editor returns to the same request with the staff reply intact', async ({ page }) => {
    const f = await fixture(page, { staff: true, items: [pending('entry_term')] });
    await f.panel.getByLabel('Reply visible to the applicant').fill('Fictional intake reply draft.');
    await f.panel.getByRole('button', { name: 'Review entry-term correction', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Current entry term');
    await page.getByRole('button', { name: 'Back to application', exact: true }).click();
    await expect(f.panel.getByLabel('Reply visible to the applicant')).toHaveValue('Fictional intake reply draft.');
    expect(f.errors).toEqual([]);
});
test('follow-up queue opens applicant requests without staff checklist work and restores the accepted filter', async ({ page }) => {
    const f = await fixture(page, { staff: true, items: [pending()] });
    await page.route('**/sis/admissions/follow-ups/?*', route => route.fulfill({ json: {
        items: [{ id: id(1), application_id: id(1), given_name: 'Fictional', family_name: 'Applicant',
            institutional_id: 'F-123', office: null, assignee_name: 'Unassigned', work_status: null,
            next_due_on: null, requests_pending: 1, casework_missing: true }], next_after: null, today: '2026-11-24',
        scope: new URL(route.request().url()).searchParams.get('scope'), due: false, after: null,
    } }));
    await page.locator('#record-drawer .btn-close').click();
    await workspaceTool(page, 'Open admissions follow-up queue');
    await page.getByLabel('Assignment', { exact: true }).selectOption('unassigned');
    await page.getByRole('button', { name: 'Refresh queue', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Staff checklist not started');
    await expect(page.locator('#drawer-body')).toContainText('Applicant correction requests: 1');
    await page.getByRole('button', { name: 'Open application', exact: true }).click();
    await expect(f.panel).toBeVisible();
    await expect(f.panel).toContainText('Fictional <img src=x onerror=alert(1)> request.');
    await page.getByRole('button', { name: 'Back to follow-up queue', exact: true }).click();
    await expect(page.getByLabel('Assignment', { exact: true })).toHaveValue('unassigned');
    expect(f.errors).toEqual([]);
});
test('owner reads the staff reply from the existing admissions update without loading student context', async ({ page }) => {
    const f = await fixture(page, { updates: true, items: [{ ...pending(), status: 'closed', version: 1,
        resolution: 'Fictional owner-visible resolution.', resolved_at: '2026-11-24T10:01:00Z' }] });
    const draft = f.panel.getByLabel('Describe the correction you would like');
    await draft.fill('Fictional question kept while reading an earlier response.');
    await page.getByRole('button', { name: 'Review admissions replies', exact: true }).press('Enter');
    await expect(f.panel.getByRole('button', { name: 'Admissions replies', exact: true })).toBeFocused();
    await expect(f.panel).toContainText('Fictional owner-visible resolution.');
    await f.panel.getByRole('button', { name: 'Open requests', exact: true }).press('Enter');
    await expect(draft).toHaveValue('Fictional question kept while reading an earlier response.');
    expect(f.reads.some(path => path === '/portal/api/me/')).toBe(false);
    expect(f.writes.filter(write => write.path.endsWith('/read/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});
for (const theme of ['campus-quad', 'campus-horizon']) test(theme + ' exposes the same private owner correction workflow', async ({ page }) => {
    const f = await fixture(page, { theme, form: true });
    await f.panel.getByLabel('What needs attention?').selectOption('answers');
    await f.panel.getByLabel('Describe the correction you would like').fill('Fictional inherited-theme request.');
    await f.panel.getByRole('button', { name: 'Send request', exact: true }).click();
    await expect(f.panel).toContainText('Awaiting admissions review');
    expect(f.errors).toEqual([]);
});
test('unsent staff reply survives failed refresh and closing the drawer requires a deliberate discard', async ({ page }) => {
    const f = await fixture(page, { staff: true, items: [pending('entry_term')] });
    await f.panel.getByLabel('Reply visible to the applicant').fill('Fictional unsent reply.');
    await page.route('**/change-requests/?*', route => route.fulfill({ status: 503, json: { message: 'Fictional temporary outage.' } }));
    await f.panel.getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await expect(f.panel).toContainText('could not be refreshed');
    await expect(f.panel.getByLabel('Reply visible to the applicant')).toHaveValue('Fictional unsent reply.');
    page.once('dialog', dialog => dialog.dismiss());
    await page.locator('#record-drawer .btn-close').click();
    await expect(f.panel).toBeVisible();
    expect(f.writes.filter(write => write.path.includes('/change-requests/'))).toEqual([]); expect(f.errors).toEqual([]);
});
for (const staff of [false, true]) test(`${staff ? 'staff' : 'owner'} correction controls support narrow enlarged text and keyboard/WCAG`, async ({ page }) => {
    const f = await fixture(page, { staff, form: true, items: staff ? [pending('answers')] : [] });
    await page.setViewportSize({ width: 320, height: 850 });
    await page.addStyleTag({ content: 'html { font-size: 32px; }' });
    await expect(f.panel.locator('textarea').first()).toBeVisible();
    await expect.poll(async () => (await f.panel.locator('textarea').first().boundingBox()).width).toBeGreaterThan(175);
    await f.panel.locator('textarea').first().focus(); await page.keyboard.type('Fictional keyboard draft.');
    await page.screenshot({ path: `/tmp/etsis-admission-changes-${staff ? 'staff' : 'owner'}-phone.png` });
    expect(await f.panel.evaluate(el => [...el.querySelectorAll('*')].filter(child => child.getBoundingClientRect().right > el.getBoundingClientRect().right + 1)
        .map(child => ({ tag: child.tagName, class: child.className, width: child.getBoundingClientRect().width })))).toEqual([]);
    expect((await new AxeBuilder({ page }).include(staff ? '#record-drawer' : 'main').analyze()).violations).toEqual([]);
    expect(f.errors).toEqual([]);
});

async function answerRequestReview(page) {
    await page.getByRole('button', { name: 'Request corrections', exact: true }).click();
    await page.getByLabel('Instructions for the applicant', { exact: true }).fill('Fictional original correction instructions.');
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
}

test('an uncertain answer request locks instructions, editing and version selection until exact recovery', async ({ page }) => {
    const f = await fixture(page, { staff: true, form: true });
    await answerRequestReview(page);
    const commands = [];
    await page.route('**/answers/commit/', async route => {
        commands.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        if (commands.length === 1) return route.fulfill({ status: 503, json: { error: 'Fictional upstream private detail.' } });
        expect(commands[1]).toEqual(commands[0]); return route.fallback();
    });
    await page.getByRole('button', { name: 'Send request', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Edit changes', exact: true })).toBeDisabled();
    await expect(page.getByLabel('Answer version', { exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Application answers', exact: true })).toBeDisabled();
    await expect(page.locator('#drawer-body')).not.toContainText('Fictional upstream private detail.');
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await page.screenshot({ path: '/tmp/etsis-answer-correction-recovery-phone.png', fullPage: true });
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
    await retry.focus(); await expect(retry).toBeFocused(); await retry.press('Space');
    await expect(page.getByRole('heading', { name: 'Corrections requested', exact: true })).toBeVisible();
    expect(commands).toHaveLength(2); expect(f.errors).toEqual([]);
});

test('a definite answer conflict disables its old proof while retaining instructions for a fresh review', async ({ page }) => {
    const f = await fixture(page, { staff: true, form: true });
    await answerRequestReview(page);
    await page.route('**/answers/commit/', route => route.fulfill({ status: 409, json: { error: 'Fictional changed request.' } }), { times: 1 });
    await page.getByRole('button', { name: 'Send request', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Send request', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Edit changes', exact: true }).click();
    await expect(page.getByLabel('Instructions for the applicant', { exact: true })).toHaveValue('Fictional original correction instructions.');
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    await page.getByRole('button', { name: 'Send request', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Corrections requested', exact: true })).toBeVisible();
    expect(f.writes.filter(c => c.path.endsWith('/answers/review/'))).toHaveLength(2);
    expect(f.errors).toEqual([]);
});

test('changed instructions invalidate a pending answer review without discarding the current draft', async ({ page }) => {
    const f = await fixture(page, { staff: true, form: true });
    let release, arrived;
    const hold = new Promise(resolve => { release = resolve; });
    const pendingReview = new Promise(resolve => { arrived = resolve; });
    await page.route('**/answers/review/', async route => { arrived(); await hold; await route.fallback(); });
    await page.getByRole('button', { name: 'Request corrections', exact: true }).click();
    await page.getByLabel('Instructions for the applicant', { exact: true }).fill('Fictional earlier instructions.');
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    await pendingReview;
    await page.getByLabel('Instructions for the applicant', { exact: true }).fill('Fictional current instructions.');
    release();
    await expect(page.getByRole('status').filter({ hasText: 'Your answers or instructions changed' })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Send request', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Instructions for the applicant', { exact: true })).toHaveValue('Fictional current instructions.');
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional current instructions.');
    expect(f.errors).toEqual([]);
});

test('an accepted answer action with a failed refresh requires current answers before another write', async ({ page }) => {
    const f = await fixture(page, { staff: true, form: true });
    await answerRequestReview(page);
    await page.route('**/answers/', route => route.fulfill({ status: 503, json: { error: 'Fictional unavailable refresh.' } }), { times: 1 });
    await page.getByRole('button', { name: 'Send request', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Your changes were saved. Reload Application answers');
    await expect(page.getByRole('button', { name: 'Send request', exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Edit changes', exact: true })).toBeDisabled();
    await expect(page.getByLabel('Answer version', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Application answers', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Corrections requested', exact: true })).toBeVisible();
    expect(f.writes.filter(c => c.path.endsWith('/answers/commit/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test('a delayed answer save cannot restore a closed application drawer', async ({ page }) => {
    const f = await fixture(page, { staff: true, form: true });
    await answerRequestReview(page);
    let release, arrived;
    const hold = new Promise(resolve => { release = resolve; });
    const pendingSave = new Promise(resolve => { arrived = resolve; });
    await page.route('**/answers/commit/', async route => { arrived(); await hold; await route.fallback(); });
    await page.getByRole('button', { name: 'Send request', exact: true }).click();
    await pendingSave;
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await expect(page.locator('#record-drawer')).toBeHidden();
    const accepted = page.waitForResponse(r => r.url().endsWith('/answers/commit/'));
    release(); await accepted;
    await expect(page.locator('#record-drawer')).toBeHidden();
    expect(f.reads.filter(path => path.endsWith('/answers/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});


test('loss of answer access retires a private applicant follow-up draft', async ({ page }) => {
    const f = await fixture(page, { form: true });
    await f.panel.getByLabel('What needs attention?').selectOption('answers');
    await f.panel.getByLabel('Describe the correction you would like').fill('Fictional correction in progress.');
    await page.route('**/answers/', route => route.fulfill({ status: 403, json: {} }));
    await f.panel.getByRole('button', { name: 'Check my submitted answers' }).press('Enter');
    await expect(page.getByText(/could not verify the applicant/)).toBeFocused();
    await expect(f.panel).toHaveCount(0);
    await expect(page.getByRole('button', { name: /^View answers for/ })).toHaveCount(0);
    expect(f.writes).toEqual([]);
    expect(f.errors).toEqual([]);
});

test('a correction shortcut waits for the closed list and returns to the active draft', async ({ page }) => {
    const f = await fixture(page, { items: [pending()] });
    const draft = f.panel.getByLabel('Describe the correction you would like');
    await draft.fill('Fictional unsent note.');
    await page.getByRole('button', { name: /^Next steps/ }).first().click();
    const shortcut = page.getByRole('button', { name: 'Review open correction requests', exact: true });
    await expect(shortcut).toBeEnabled();
    let resume;
    const held = new Promise(resolve => { resume = resolve; });
    await page.route('**/change-requests/?finished=1', async route => {
        await held;
        await route.fallback();
    });
    await f.panel.getByRole('button', { name: 'Closed requests', exact: true }).click();
    await expect(shortcut).toBeDisabled();
    resume();
    await expect(shortcut).toBeEnabled();
    await shortcut.click();
    await expect(f.panel.getByRole('button', { name: 'Open requests', exact: true })).toBeFocused();
    await expect(draft).toHaveValue('Fictional unsent note.');
    expect(f.writes).toEqual([]);
    expect(f.errors).toEqual([]);
});

test('admissions replies to a fee question without opening financial details or changing the assessment', async ({ page }) => {
    const f = await fixture(page, { staff: true, items: [pending('fee')] });
    const card = f.panel.getByRole('article');
    await expect(card.getByRole('heading')).toHaveText('Application fee');
    await expect(card).toContainText('does not change the fee or issue a refund');
    await expect(card.getByRole('link')).toHaveCount(0);
    await card.getByLabel('Reply visible to the applicant').fill('Fictional assessment reply.');
    await card.getByRole('button', { name: 'Reply and close follow-up' }).press('Enter');
    await expect(card).toHaveCount(0);
    await f.panel.getByRole('button', { name: 'Closed requests' }).press('Enter');
    await expect(card).toContainText('Fictional assessment reply.');
    expect(f.writes.map(row => row.path)).toEqual([`/sis/applications/${id(1)}/change-requests/close/`]);
    expect(f.reads.some(path => path.includes('service-fees'))).toBe(false);
    expect(f.errors).toEqual([]);
});

for (const action of ['request', 'cancel', 'close']) {
    test('a mismatched ' + action + ' confirmation keeps the captured follow-up until its own receipt verifies', async ({ page }) => {
        const staff = action === 'close';
        const f = await fixture(page, { staff, items: action === 'request' ? [] : [pending()] });
        const draft = f.panel.locator('textarea').first();
        if (action !== 'cancel') await draft.fill('Fictional retained explanation.');
        const reference = id(action === 'request' ? 11 : 10);
        const status = { request: 'requested', cancel: 'cancelled', close: 'closed' }[action];
        let writes = 0;
        await page.route('**/change-requests/' + action + '/', route => {
            writes++;
            return route.fulfill({ json: { application_id: id(1), application_revision: 0, area: 'program',
                id: action === 'request' ? id(77) : reference,
                status: action === 'close' ? 'cancelled' : status, version: action === 'close' ? 1 : 0 } });
        });
        const receipt = { application_id: id(1), request_id: reference, status, area: 'program', at: '2026-11-24T10:00:00Z' };
        const replies = [{ ...receipt, area: 'entry_term' }, { ...receipt, at: '2026-02-30T10:00:00Z' }, receipt];
        await page.route('**/change-requests/receipts/', route => route.fulfill({ json: { items: [replies.shift()] } }));
        const name = { request: 'Send request', cancel: 'Cancel request', close: 'Reply and close follow-up' }[action];
        await f.panel.getByRole('button', { name, exact: true }).press('Enter');
        const check = f.panel.getByRole('button', { name: 'Check saved follow-up' });
        await expect(check).toBeEnabled();
        for (let round = 0; round < 2; round++) {
            await check.press('Enter');
            await expect(f.panel.getByText(/No matching receipt/)).toBeFocused();
            if (action !== 'cancel') await expect(draft).toHaveValue('Fictional retained explanation.');
        }
        await check.press('Enter');
        await expect(f.panel).toContainText('Follow-up saved.');
        await expect(check).toBeHidden();
        expect(writes).toBe(1);
        expect(f.errors).toEqual([]);
    });
}

test('loss of verified fee access retires the shortcut without reclassifying a draft', async ({ page }) => {
    const f = await fixture(page, { form: true });
    await page.route('**/change-requests/?*', route => route.fulfill({ json: {
        application_id: id(1), channel: 'owner', finished: false, after: null, items: [], next_after: null,
        new_id: id(17), application_revision: 0, application_status: 'submitted',
        areas: ['program', 'entry_term', 'fee'], requestable_areas: ['program', 'entry_term', 'fee'],
    } }), { times: 1 });
    const refresh = f.panel.getByRole('button', { name: 'Refresh requests', exact: true });
    await refresh.press('Enter');
    const topic = f.panel.getByLabel('What needs attention?');
    await topic.selectOption('fee');
    const draft = f.panel.getByLabel('Describe the correction you would like');
    await draft.fill('Fictional application fee question.');
    const shortcut = f.panel.getByRole('button', { name: 'Check my application fee' });
    await expect(shortcut).toBeVisible();
    await refresh.press('Enter');
    await expect(shortcut).toHaveCount(0);
    await expect(topic).toHaveValue('fee');
    await expect(draft).toHaveValue('Fictional application fee question.');
    await expect(f.panel.getByRole('button', { name: 'Send request' })).toBeDisabled();
    expect(f.writes).toEqual([]);
});

for (const status of ['withdrawn', 'rejected', 'matriculated']) {
    test('only a verified fee remains available without a recorded decision topic when the application is ' + status, async ({ page }) => {
        const f = await fixture(page, { form: true });
        await page.route('**/change-requests/?*', route => route.fulfill({ json: {
            application_id: id(1), channel: 'owner', finished: false, after: null, items: [], next_after: null,
            new_id: id(17), application_revision: 2, application_status: status,
            areas: ['program', 'entry_term', 'offer', 'fee'], requestable_areas: ['fee'],
        } }));
        await f.panel.getByRole('button', { name: 'Refresh requests', exact: true }).press('Enter');
        const topic = f.panel.getByLabel('What needs attention?');
        await expect(topic).toHaveValue('fee');
        await expect(topic.locator('option')).toHaveCount(1);
        await expect(f.panel).toContainText('You can still ask about the original application fee.');
        await expect(f.panel.getByRole('button', { name: 'Check my application fee' })).toBeVisible();
        await expect(f.panel.getByRole('button', { name: 'Send request' })).toBeEnabled();
        expect(f.writes).toEqual([]);
    });
}

test('staff can answer a decision question after the application moves on without a correction action', async ({ page }) => {
    const f = await fixture(page, { staff: true, items: [pending('decision')] });
    const card = f.panel.getByRole('article');
    await expect(card.getByRole('heading')).toHaveText('Admission decision');
    await expect(card).toContainText('does not file an appeal');
    await expect(card.getByRole('button', { name: 'Review application history', exact: true })).toBeVisible();
    await expect(card.getByRole('button')).toHaveCount(2);
    await card.getByLabel('Reply visible to the applicant').fill('Fictional next steps.');
    await card.getByRole('button', { name: 'Reply and close follow-up' }).press('Enter');
    await expect(card).toHaveCount(0);
    await f.panel.getByRole('button', { name: 'Closed requests' }).press('Enter');
    await expect(card).toContainText('Fictional next steps.');
    expect(f.writes.map(row => row.path)).toEqual([`/sis/applications/${id(1)}/change-requests/close/`]);
    expect(f.errors).toEqual([]);
});

test('questions from stale next steps never direct the applicant to a different topic', async ({ page }) => {
    const f = await fixture(page);
    await page.route('**/next-steps/', route => route.fulfill({ json: {
        application_id: id(1), program_id: id(3), entry_term_id: id(4), application_status: 'accepted', offer_status: 'cancelled',
        fee_id: id(91), next_step: '', office: 'Admissions', items: [],
    } }));
    await page.getByRole('button', { name: /^Next steps/ }).first().press('Enter');
    for (const topic of ['admission offer', 'application fee']) {
        const shortcut = page.getByRole('button', { name: 'Review ' + topic + ' questions' });
        const count = f.reads.length;
        await shortcut.press('Enter');
        const alert = f.panel.getByText('This topic is no longer available. Reload next steps to review your options.');
        await expect(alert).toBeFocused();
        expect(f.reads.length).toBeGreaterThan(count);
        await expect(f.panel.getByLabel('What needs attention?')).not.toBeFocused();
    }
    expect(f.writes).toEqual([]);
    expect(f.errors).toEqual([]);
});

for (const [field, value] of [['application_id', id(2)], ['application_revision', 7], ['area', 'entry_term']]) {
    test('a follow-up confirmation for another ' + field + ' keeps the original request available for verification', async ({ page }) => {
        const f = await fixture(page);
        const text = 'Fictional program correction';
        const draft = f.panel.getByLabel('Describe the correction you would like');
        await draft.fill(text);
        let writes = 0;
        await page.route('**/change-requests/request/', route => {
            writes++;
            return route.fulfill({ json: { application_id: id(1), application_revision: 0, area: 'program',
                id: id(11), status: 'requested', version: 0, [field]: value } });
        });
        await f.panel.getByRole('button', { name: 'Send request', exact: true }).press('Enter');
        await expect(f.panel.getByRole('button', { name: 'Check saved follow-up' })).toBeEnabled();
        await expect(f.panel).not.toContainText('Follow-up saved.');
        await expect(draft).toHaveValue(text);
        expect(writes).toBe(1);
        expect(f.errors).toEqual([]);
    });
}

for (const change of ['replacement', 'owner', 'history denied']) {
    test('decision reply does not transfer on history return after ' + change, async ({ page }) => {
        const items = [pending('decision')];
        const f = await fixture(page, { staff: true, items });
        await page.route('**/decision/history/', route => change === 'history denied'
            ? route.fulfill({ status: 403, json: {} })
            : route.fulfill({ json: { application_id: id(1), current_version: 0, through_version: 0,
                current_status: 'submitted', history_recorded: false, earlier_history_unknown: true,
                items: [], next_cursor: null, submission: null } }));
        const reply = f.panel.getByLabel('Reply visible to the applicant');
        await reply.fill('Fictional original decision reply.');
        await f.panel.getByRole('button', { name: 'Review application history' }).press('Enter');
        const drawer = page.locator('#drawer-body');
        const back = drawer.getByRole('button', { name: 'Back to application', exact: true });
        if (change === 'history denied') {
            await expect(drawer).toContainText('Private application history has been cleared');
            await expect(back).toHaveCount(0);
            await expect(reply).toHaveCount(0);
        } else {
            if (change === 'owner') items[0].owner_changed = true;
            else items[0] = { ...pending('withdrawal'), id: id(18) };
            await back.press('Enter');
            await expect(f.panel.getByRole('alert').filter({ hasText: 'The original question' })).toBeFocused();
            await expect(reply).toHaveValue('');
        }
        expect(f.writes).toEqual([]);
        expect(f.errors).toEqual([]);
    });
}

for (const [state, deadline] of [
    ['pending', '2027-02-30T23:59:59-05:00'],
    ['accepted', '2027-02-28T23:59:59-05:00'],
]) {
    test('next steps retire a mismatched deadline on a ' + state + ' offer', async ({ page }) => {
        const f = await fixture(page);
        const current = { application_id: id(1), program_id: id(3), entry_term_id: id(4),
            application_status: 'accepted', offer_status: 'pending', offer_respond_by: '2027-02-28T23:59:59-05:00',
            timezone: 'America/New_York', next_step: 'Fictional private guidance', office: 'Admissions', items: [] };
        await page.route('**/next-steps/', route => route.fulfill({ json: current }));
        await page.getByRole('button', { name: /^Next steps/ }).first().press('Enter');
        const region = page.getByRole('region', { name: 'Application next steps', exact: true });
        // A date-only deadline reads as the end of that day in the zone it was chosen in, named.
        await expect(region).toContainText(/Offer response deadline · end of Feb 28, 2027 \(11:59\sPM Eastern Standard Time\)/);
        await expect(region.locator('time')).toHaveAttribute('datetime', '2027-02-28T23:59:59-05:00');
        current.offer_status = state;
        current.offer_respond_by = deadline;
        await region.getByRole('button', { name: 'Reload next steps' }).press('Enter');
        await expect(region.getByRole('alert')).toBeVisible();
        await expect(region).not.toContainText('Fictional private guidance');
        await expect(region.locator('time')).toHaveCount(0);
        expect(f.writes).toEqual([]);
        expect(f.errors).toEqual([]);
    });
}
