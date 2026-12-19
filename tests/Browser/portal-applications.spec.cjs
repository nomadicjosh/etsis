const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = number => String(number).padStart(26, '0');
const person = id(3), first = id(11), second = id(12), direct = id(13), receipt = id(21), otherReceipt = id(22);
const program = '01K00000000000000000000001', term = '01K00000000000000000000002', formId = id(31);
const fields = [
    { key: 'statement', label: 'Your original plans', type: 'textarea', required: true },
    { key: 'previous', label: 'Previously attended?', type: 'checkbox' },
    { key: 'credits', label: 'Other credits', type: 'number' },
];
const layout = [{ key: 'plans', label: 'Your next chapter', help: 'A fictional application.', columns: [['statement'], ['previous', 'credits']] }];
const row = (application, submission, code, title, status = 'submitted') => ({
    id: application, person_id: person, program_id: id(99), entry_term_id: id(98), status,
    program_code: code, program_title: title, term_code: '26/FA', submission_id: submission,
});
const record = (application, text) => ({ application_id: application,
    submission_id: application === first ? receipt : otherReceipt,
    form: { id: formId, name: application === first ? 'Original Arts application' : 'Original Science application', fields, layout },
    answers: { statement: text, previous: false, credits: 0 },
});

async function fixture(page, { applications = [
    row(first, receipt, 'DIP.ART', 'Studio Arts', 'accepted'),
    row(second, otherReceipt, 'BS.SCI', 'Applied Science', 'matriculated'),
    row(direct, null, 'BA.HIST', 'History'),
], nextAfter = null, answer = null, refresh = null, education = null, nextSteps = null, profileRequests = null, verification = null } = {}) {
    const reads = [], writes = [], errors = [], overviewReads = [], statusReads = [];
    const me = { person: { id: person }, applications, students: [], contact: {}, accounts: [], news: [] };
    page.on('pageerror', error => errors.push(error.message));
    await page.route(/\/(?:portal\/api|sis\/(?:forms|form-submissions))\//, async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        let json = {};
        if (path === '/portal/api/service-fees/page/') json = { purpose: 'application', items: [], next_after: null, person_id: person, after: null };
        else if (path === '/portal/api/service-fees/prepare/') json = { required: false, fee_id: null, cleared: true };
        else if (path.startsWith('/portal/api/email-verification/') && verification) return verification(route);
        else if (path === '/portal/api/me/') { overviewReads.push(path); json = me; }
        else if (path === '/portal/api/registration-open/') json = { items: [], next_after: null };
        else if (/^\/portal\/api\/(?:[a-z]+-updates|announcements)\/$/.test(path)) json = { items: [], next: null };
        else if (path === '/portal/api/notification-preferences/') json = {
            preferences: { sound: false, sound_id: 'tone', keep_visible: false }, revision: 0, person_id: person, own: true,
        };
        else if (/^\/portal\/api\/applications\/[^/]+\/next-steps\/$/.test(path)) {
            if (nextSteps) return nextSteps(route);
            json = { application_id: path.split('/')[4], office: '', next_step: '', items: [] };
        }
        else if (path.startsWith('/portal/api/profile-update-requests/')) {
            if (profileRequests) return profileRequests(route);
            json={person_id: person, channel: 'owner', area: new URL(req.url()).searchParams.get('area'),
                finished: false, after: null, items:[],next_after:null,new_id:id(90),areas:{education:'Educational background'}};
        }
        else if (path === '/portal/api/education/') {
            if (education) return education(route);
            json = { entries: [], version: 0 };
        }
        else if (path === '/portal/api/applications/') {
            expect(req.method()).toBe('GET');
            statusReads.push(path);
            if (refresh && statusReads.length > 1) return refresh(route, statusReads.length - 1, me);
            json = { person_id: person, items: me.applications, next_after: nextAfter };
        }
        else if (/^\/portal\/api\/applications\/[^/]+\/answers\/$/.test(path)) {
            expect(req.method()).toBe('GET');
            expect(req.headers()['x-profile-person']).toBe(person);
            reads.push(path);
            if (answer) return answer(route, path, reads.length);
            const application = path.split('/')[4];
            json = record(application, application === first
                ? '<img src=x onerror=alert(1)>\nFictional original plan.' : 'Fictional second plan.');
        } else if (path === `/sis/forms/programs/${program}/active/`) {
            json = { id: formId, name: 'Current application', application_program_id: program, submission_id: receipt,
                fields: [{ key: 'new_note', label: 'New application note', type: 'text', required: true }] };
        } else if (path === `/sis/forms/${formId}/submissions/`) {
            expect(req.headers()['x-csrf-token']).toBe('fictional-test-token');
            writes.push(JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')));
            me.applications.push(row(first, receipt, 'BS.CS', 'Computer Science'));
            json = { id: first, submission_id: receipt, status: 'submitted' };
        } else throw new Error(`Unexpected request: ${path}`);
        await route.fulfill({ json, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto(`/portal/apply/${verification ? '?verify=1' : ''}`);
    await expect(page.getByRole('heading', { name: 'Make this path your own' })).toBeVisible();
    return { reads, writes, errors, overviewReads, statusReads };
}
async function openNewApplication(page) {
    await page.getByLabel('Choose your academic program').selectOption(program);
    await page.getByLabel('When would you like to begin?').selectOption(term);
    await page.getByRole('button', { name: 'Continue to your application' }).click();
    await page.getByRole('textbox', { name: 'New application note', exact: true }).fill('Unsaved fictional new answer.');
}
async function accessible(page) {
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => ({ id: item.id, nodes: item.nodes.map(node => node.target) }))).toEqual([]);
}

test('owners open retained answers on demand without losing a new application or storing private answers', async ({ page }) => {
    const { reads, writes, errors } = await fixture(page);
    const list = page.getByRole('table', { name: 'Your admissions applications' });
    await expect(list).toContainText('DIP.ART · Studio Arts');
    await expect(list).toContainText('No form answers');
    await expect(list.getByRole('row').filter({ hasText: 'DIP.ART' })).toContainText('your next steps');
    const studentRow = list.getByRole('row').filter({ hasText: 'BS.SCI' });
    await expect(studentRow).toContainText('Student record linked');
    await expect(studentRow.getByRole('link', { name: 'My campus', exact: true })).toHaveAttribute('href', '/portal/student/');
    expect(reads).toHaveLength(0);
    await openNewApplication(page);
    const trigger = list.getByRole('button', { name: /View answers for DIP.ART/ });
    await trigger.focus(); await page.keyboard.press('Enter');
    const viewer = page.locator('.campus-application-answers');
    await expect(viewer.getByRole('heading', { name: 'Original Arts application' }).first()).toBeFocused();
    await expect(viewer.getByRole('status').filter({hasText:'Your submitted answers are ready.'})).toHaveText('Your submitted answers are ready.');
    await expect(viewer.getByRole('group', { name: 'Your next chapter' })).toBeVisible();
    await expect(viewer.locator('[data-answer-key="previous"] dd')).toHaveText('No');
    await expect(viewer.locator('[data-answer-key="credits"] dd')).toHaveText('0');
    await expect(viewer).toContainText('<img src=x onerror=alert(1)>');
    await expect(viewer.locator('img, input, textarea')).toHaveCount(0);
    await expect(page.getByRole('textbox', { name: 'New application note', exact: true })).toHaveValue('Unsaved fictional new answer.');
    await accessible(page);
    await page.screenshot({ path: 'test-results/portal-submitted-application-desktop.png', fullPage: true });
    await page.setViewportSize({ width: 320, height: 800 });
    const reflow = await page.evaluate(() => ({ page: document.documentElement.scrollWidth, viewport: innerWidth,
        boxes: [...document.querySelectorAll('.campus-student-main, .campus-surface, .table-responsive, .campus-application-answers, .application-fields, .application-container, .application-review-title')]
            .map(element => ({ class: element.className, width: element.getBoundingClientRect().width, right: element.getBoundingClientRect().right })),
    }));
    expect(reflow.page, JSON.stringify(reflow)).toBeLessThanOrEqual(reflow.viewport);
    await accessible(page);
    await viewer.scrollIntoViewIfNeeded();
    await page.screenshot({ path: 'test-results/portal-submitted-application-mobile.png' });
    await viewer.getByRole('button', { name: 'Close answers' }).click();
    await expect(trigger).toBeFocused();
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');
    await expect(viewer).toBeEmpty();
    await expect(viewer).toBeHidden();
    expect(await page.evaluate(() => ({ local: localStorage.length, session: sessionStorage.length }))).toEqual({ local: 0, session: 0 });
    expect(reads).toHaveLength(1); expect(writes).toHaveLength(0); expect(errors).toEqual([]);
});

test('a failed answer read has a local retry and keeps the applicant’s unsubmitted answers', async ({ page }) => {
    const { reads, errors } = await fixture(page, { answer: async (route, path, count) => {
        if (count === 1) return route.fulfill({ status: 503, json: { error: 'Fictional private upstream detail' } });
        await route.fulfill({ json: record(first, 'Fictional original answer.') });
    } });
    await openNewApplication(page);
    await page.getByRole('button', { name: /View answers for DIP.ART/ }).click();
    const viewer = page.locator('.campus-application-answers');
    await expect(viewer.getByRole('alert')).toBeFocused();
    await expect(viewer).toContainText('We couldn’t load these answers');
    await expect(page.locator('body')).not.toContainText('Fictional private upstream detail');
    await viewer.getByRole('button', { name: 'Try again' }).click();
    await expect(viewer).toContainText('Fictional original answer.');
    await expect(page.getByRole('textbox', { name: 'New application note', exact: true })).toHaveValue('Unsaved fictional new answer.');
    expect(reads).toHaveLength(2); expect(errors).toEqual([]);
});

test('closing or selecting another application prevents late reads from restoring old private answers', async ({ page }) => {
    const gates = [];
    const { reads, errors } = await fixture(page, { answer: async (route, path) => {
        if (path.includes(first)) await new Promise(resolve => gates.push(resolve));
        await route.fulfill({ json: path.includes(first) ? record(first, 'Fictional late first answer.') : record(second, 'Fictional second answer.') });
    } });
    const firstButton = page.getByRole('button', { name: /View answers for DIP.ART/ });
    const viewer = page.locator('.campus-application-answers');
    await firstButton.click(); await expect.poll(() => gates.length).toBe(1);
    await viewer.getByRole('button', { name: 'Close answers' }).click();
    await expect(firstButton).toBeFocused();
    const closed = page.waitForResponse(`**/portal/api/applications/${first}/answers/`);
    gates[0](); await (await closed).finished();
    await expect(viewer).toBeEmpty(); await expect(viewer).toBeHidden();
    await firstButton.click(); await expect.poll(() => gates.length).toBe(2);
    await page.getByRole('button', { name: /View answers for BS.SCI/ }).click();
    await expect(viewer).toContainText('Fictional second answer.');
    const late = page.waitForResponse(`**/portal/api/applications/${first}/answers/`);
    gates[1](); await (await late).finished();
    await expect(viewer).not.toContainText('Fictional late first answer.');
    await expect(viewer.getByRole('heading', { name: 'Original Science application' }).first()).toBeVisible();
    await expect(firstButton).toHaveAttribute('aria-expanded', 'false');
    expect(reads).toHaveLength(3); expect(errors).toEqual([]);
});

test('an inconsistent application reference never displays a different submission', async ({ page }) => {
    await fixture(page, { answer: route => route.fulfill({ json: record(second, 'Fictional mismatched private answer.') }) });
    await page.getByRole('button', { name: /View answers for DIP.ART/ }).click();
    const viewer = page.locator('.campus-application-answers');
    await expect(page.getByText(/could not verify the applicant/)).toBeFocused();
    await expect(viewer).toHaveCount(0);
    await expect(page.locator('body')).not.toContainText('Fictional mismatched private answer.');
    await expect(viewer.locator('.application-answer-review')).toHaveCount(0);
});

test('a newly submitted application becomes available for answer review without a page reload', async ({ page }) => {
    const { reads, writes, errors } = await fixture(page, { applications: [],
        answer: route => route.fulfill({ json: record(first, 'Unsaved fictional new answer.') }) });
    await expect(page.getByRole('heading', { name: 'Your applications', exact: true })).toHaveCount(0);
    await openNewApplication(page);
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Your applications', exact: true })).toBeVisible();
    expect(writes).toHaveLength(1); expect(reads).toHaveLength(0);
    await page.getByRole('button', { name: /View answers for BS.CS/ }).click();
    await expect(page.locator('.campus-application-answers')).toContainText('Unsaved fictional new answer.');
    expect(writes[0].submission_id).toBe(receipt); expect(errors).toEqual([]);
});

test('status refresh preserves an unfinished application and avoids another full overview read', async ({ page }) => {
    let release;
    const state = await fixture(page, { refresh: async route => {
        await new Promise(resolve => { release = resolve; });
        await route.fulfill({ json: { person_id: person, items: [row(first, receipt, 'DIP.ART', 'Studio Arts', 'rejected')] } });
    } });
    await openNewApplication(page);
    const refresh = page.getByRole('button', { name: 'Refresh status', exact: true });
    await refresh.click();
    await expect(refresh).toBeDisabled();
    await expect(refresh).toHaveAttribute('aria-busy', 'true');
    await expect(page.getByRole('status').filter({ hasText: 'Checking your application status' })).toBeVisible();
    await expect.poll(() => typeof release).toBe('function');
    release();
    await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('Not accepted');
    await expect(page.getByRole('textbox', { name: 'New application note', exact: true })).toHaveValue('Unsaved fictional new answer.');
    await expect(refresh).toBeEnabled();
    await expect(page.getByRole('status').filter({ hasText: 'Your application status is up to date.' })).toBeVisible();
    expect(state.overviewReads).toHaveLength(0); expect(state.statusReads).toHaveLength(2);
    expect(state.reads).toEqual([]); expect(state.writes).toEqual([]); expect(state.errors).toEqual([]);
});

test('a failed status refresh retains previous results and can be retried', async ({ page }) => {
    const state = await fixture(page, { refresh: (route, attempt, me) => attempt === 1
        ? route.fulfill({ status: 503, json: { error: 'Fictional unavailable service.' } })
        : route.fulfill({ json: { person_id: person, items: me.applications } }) });
    await openNewApplication(page);
    const refresh = page.getByRole('button', { name: 'Refresh status', exact: true });
    await refresh.click();
    await expect(page.getByRole('status').filter({ hasText: 'Status could not be refreshed.' })).toBeVisible();
    await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('DIP.ART');
    await expect(page.getByRole('textbox', { name: 'New application note', exact: true })).toHaveValue('Unsaved fictional new answer.');
    await refresh.click();
    await expect(page.getByRole('status').filter({ hasText: 'Your application status is up to date.' })).toBeVisible();
    expect(state.statusReads).toHaveLength(3); expect(state.overviewReads).toHaveLength(0);
    expect(state.errors).toEqual([]);
});

test('a delayed status read cannot replace the list refreshed after submission', async ({ page }) => {
    let release;
    const state = await fixture(page, { applications: [], refresh: async (route, attempt, me) => {
        if (attempt === 1) {
            await new Promise(resolve => { release = resolve; });
            return route.fulfill({ json: { person_id: person, items: [] } });
        }
        return route.fulfill({ json: { person_id: person, items: me.applications } });
    } });
    await openNewApplication(page);
    const refresh = page.getByRole('button', { name: 'Refresh status', exact: true });
    await refresh.click();
    await expect(refresh).toBeDisabled();
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('BS.CS');
    await expect.poll(() => typeof release).toBe('function');
    release();
    await expect(refresh).toBeEnabled();
    await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('BS.CS');
    expect(state.statusReads).toHaveLength(3); expect(state.overviewReads).toHaveLength(0);
    expect(state.writes).toHaveLength(1); expect(state.errors).toEqual([]);
});

test('a failed follow-up status read keeps a successful submission confirmed', async ({ page }) => {
    const state = await fixture(page, { applications: [], refresh: route =>
        route.fulfill({ status: 503, json: { error: 'Fictional unavailable status read.' } }) });
    await openNewApplication(page);
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'You’re one step closer.', exact: true })).toBeVisible();
    await expect(page.getByRole('status').filter({ hasText: 'Status could not be refreshed.' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Submit application', exact: true })).toHaveCount(0);
    expect(state.writes).toHaveLength(1); expect(state.statusReads).toHaveLength(2);
    expect(state.overviewReads).toHaveLength(0); expect(state.errors).toEqual([]);
});

test('an applicant responds to educational-background feedback without losing an application draft', async ({ page }) => {
    const updates = [];
    let background = { person_id: person, version: 2, entries: [{ key: 'college_one', institution: 'Fictional College',
        institution_code: '', start_date: '', end_date: '', major: '', degree: '', conferred_date: '',
        gpa: '7.5', gpa_max: '10', review_status: 'changes_requested', feedback: 'Please provide attendance dates.' }] };
    const state = await fixture(page, { education: route => {
        const request = route.request();
        if (request.method() === 'POST') {
            expect(request.headers()['x-csrf-token']).toBe('fictional-test-token');
            const input = JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
            updates.push(input);
            background = { person_id: person, version: 3, entries: input.entries.map(entry => ({ ...entry, review_status: 'unreviewed', feedback: '' })) };
            return route.fulfill({ json: { status: 'saved', version: 3 } });
        }
        return route.fulfill({ json: background, headers: { 'Cache-Control': 'private, no-store' } });
    } });
    await openNewApplication(page);
    await page.getByRole('button', { name: 'Institutions attended', exact: true }).click();
    const editor = page.getByRole('region', { name: 'Institutions attended editor' });
    await expect(editor).toContainText('Fictional College');
    await editor.locator('summary').filter({ hasText: 'Fictional College' }).click();
    await expect(editor).toContainText('Please provide attendance dates.');
    await editor.getByLabel('Attended from', { exact: true }).fill('2020-08-01');
    await editor.getByLabel('Attended through', { exact: true }).fill('2024-06-30');
    await editor.getByLabel('Reason for update', { exact: true }).fill('Provided the requested attendance dates.');
    await editor.getByRole('button', { name: 'Save background', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Close institutions', exact: true })).toBeFocused();
    await expect(editor.locator('fieldset')).toContainText('Not yet reviewed');
    expect(updates).toHaveLength(1); expect(updates[0].version).toBe(2);
    expect(updates[0].entries[0].review_status).toBeUndefined();
    expect(updates[0].entries[0].feedback).toBeUndefined();
    expect(updates[0].entries[0].gpa).toBe('7.5'); expect(updates[0].entries[0].gpa_max).toBe('10');
    await expect(page.getByRole('textbox', { name: 'New application note', exact: true })).toHaveValue('Unsaved fictional new answer.');
    await expect(editor.getByText('Review entry', { exact: true })).toHaveCount(0);
    await accessible(page);
    expect(state.errors).toEqual([]); expect(state.overviewReads).toHaveLength(0);
});

test('applicant next steps load on demand without replacing an unfinished application', async ({ page }) => {
    const requests = [];
    const state = await fixture(page, { nextSteps: route => {
        requests.push(route.request().url());
        return route.fulfill({ json: { application_id: new URL(route.request().url()).pathname.split('/')[4],
            program_id: id(99), entry_term_id: id(98), application_status: 'submitted', office: 'Admissions', today: '2026-11-30', next_step: 'Arrange your previous transcript.', items: [
            { label: 'Previous transcript', reference: 'a'.repeat(64),
                instructions: '<img src=x onerror=alert(1)> Contact admissions for delivery.',
                needed: true, status: 'pending', due_on: '2026-12-01' },
        ] } });
    } });
    expect(requests).toEqual([]);
    await openNewApplication(page);
    await page.getByRole('button', { name: /Next steps for DIP.ART/ }).click();
    const steps = page.getByRole('region', { name: 'Application next steps', exact: true });
    await expect(steps).toContainText('Arrange your previous transcript.');
    await expect(steps).toContainText('Requested for review');
    await expect(steps).toContainText('<img src=x onerror=alert(1)>');
    await expect(steps.locator('img')).toHaveCount(0);
    const base = new URL(requests[0]).pathname.replace(/next-steps\/$/, '');
    const handoffs = [];
    await page.route('**/portal/api/applications/*/documents/', route => {
        handoffs.push(new URL(route.request().url()).pathname);
        return route.fulfill({ json: { application_id: base.split('/applications/')[1].split('/')[0],
            channel: 'owner', items: [], enabled: false } });
    });
    await page.route('**/portal/api/applications/*/offer/', route => {
        handoffs.push(new URL(route.request().url()).pathname);
        return route.fulfill({ json: { application_id: base.split('/applications/')[1].split('/')[0],
            channel: 'owner', application_status: 'submitted', entry_review_required: false, withdrawal_pending: false, response_open: false, offer: null } });
    });
    await steps.getByRole('button', { name: 'Open this application’s documents', exact: true }).press('Enter');
    await expect(page.getByRole('region', { name: 'Application documents', exact: true })).toContainText('No documents have been uploaded.');
    expect(handoffs).toEqual([base + 'documents/']);
    await steps.getByRole('button', { name: 'Check this application’s admission offer', exact: true }).press('Enter');
    await expect(page.getByRole('region', { name: 'Admission offer', exact: true }).getByRole('heading', { name: 'Admission offer', exact: true })).toBeFocused();
    expect(handoffs).toEqual([base + 'documents/', base + 'offer/']);
    await expect(page.getByRole('textbox', { name: 'New application note', exact: true })).toHaveValue('Unsaved fictional new answer.');
    expect(requests).toHaveLength(1); expect(state.writes).toEqual([]); expect(state.errors).toEqual([]);
    await accessible(page);
});


test('applicant education follow-up stays beside an unfinished application and uses the existing editor', async ({page}) => {
    const educationWrites=[], replies=[];
    let responded=false;
    let background={person_id:person,version:1,entries:[{key:'college_one',institution:'Fictional College',
        start_date:'2020-08-01',end_date:'2024-05-01',review_status:'changes_requested',feedback:'Check attendance.'}]};
    const state=await fixture(page,{
        education:async route=>{
            const req=route.request();
            if (req.method()==='POST') {
                const data=JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json'));
                educationWrites.push(data);background={person_id:person,version:2,entries:data.entries.map(entry=>({...entry,review_status:'unreviewed',feedback:''}))};
                return route.fulfill({json:{status:'saved',version:2}});
            }
            return route.fulfill({json:background});
        },
        profileRequests:async route=>{
            const req=route.request();
            if (req.method()==='POST') {
                expect(req.headers()['x-csrf-token']).toBe('fictional-test-token');
                replies.push(JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')));
                responded=true;return route.fulfill({json:{id:id(91),status:'responded',version:1,
                    person_id: person, channel: 'owner', area: 'education', action: 'respond'}});
            }
            expect(new URL(req.url()).searchParams.get('area')).toBe('education');
            return route.fulfill({json:{person_id: person, channel: 'owner', area: 'education', finished: false,
                after: null, items:[{owner_changed: false, id:id(91),area:'education',status:responded?'responded':'requested',
                version:responded?1:0,instructions:'Please correct the attendance date.',response:responded?'Dates corrected.':null,
                created_at:'2026-11-21T12:00:00Z'}],next_after:null,new_id:id(92),areas:{education:'Educational background'}}});
        },
    });
    await openNewApplication(page);
    await page.getByRole('button',{name:'Education update requests',exact:true}).click();
    const updates=page.getByRole('region',{name:'Education update requests',exact:true});
    await updates.getByRole('button',{name:'Open educational background',exact:true}).click();
    const editor=page.getByRole('region',{name:'Institutions attended editor',exact:true});
    await editor.getByText('Fictional College',{exact:true}).click();
    await editor.getByLabel('Attended through',{exact:true}).fill('2024-06-01');
    await editor.getByLabel('Reason for update',{exact:true}).fill('Fictional corrected attendance.');
    await editor.getByRole('button',{name:'Save background',exact:true}).click();
    await expect(editor).toContainText('Not yet reviewed');
    await updates.getByLabel('Update for staff',{exact:true}).fill('Dates corrected.');
    await updates.getByRole('button',{name:'Send update for review',exact:true}).click();
    await expect(updates).toContainText('Ready for staff review');
    await expect(page.getByRole('textbox',{name:'New application note',exact:true})).toHaveValue('Unsaved fictional new answer.');
    expect(educationWrites).toHaveLength(1);expect(replies).toHaveLength(1);expect(state.writes).toHaveLength(0);
    await page.setViewportSize({width:320,height:1000});await accessible(page);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    expect(state.errors).toEqual([]);
});


test('identity follow-up beside an application preserves new answers and sends only a review reply', async ({ page }) => {
    const profileWrites = [], profileReads = [];
    let responded = false;
    const f = await fixture(page, { applications: [], profileRequests: async route => {
        const req = route.request(), url = new URL(req.url());
        profileReads.push(url.pathname);
        if (url.pathname.endsWith('/identity/')) return route.fulfill({ json: {
            person_id: person, channel: 'owner', given_name: 'Fictional <name>', family_name: 'Applicant', institutional_id: 'P-001',
        } });
        if (req.method() === 'POST') {
            profileWrites.push({ data: JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')),
                csrf: req.headers()['x-csrf-token'] });
            responded = true; return route.fulfill({ json: { id: id(94), status: 'responded', version: 1,
                person_id: person, channel: 'owner', area: 'identity', action: 'respond' } });
        }
        expect(url.searchParams.get('area')).toBe('identity');
        return route.fulfill({ json: { person_id: person, channel: 'owner', area: 'identity', finished: false,
            after: null, items: [{ owner_changed: false, id: id(94), area: 'identity', status: responded ? 'responded' : 'requested',
            version: responded ? 1 : 0, created_at: '2026-11-23T12:00:00Z',
            instructions: 'Check the fictional recorded name.', response: responded ? 'Fictional spelling correction.' : null,
        }], next_after: null, new_id: id(95) } });
    } });
    await openNewApplication(page);
    await page.getByRole('button', { name: 'Identity correction requests', exact: true }).click();
    const panel = page.getByRole('region', { name: 'Identity correction requests', exact: true });
    await panel.getByLabel('Update for staff', { exact: true }).fill('Fictional spelling correction.');
    await panel.getByRole('button', { name: 'Review recorded identity', exact: true }).click();
    await expect(panel).toContainText('Fictional <name>');
    await expect(page.getByRole('textbox', { name: 'New application note', exact: true })).toHaveValue('Unsaved fictional new answer.');
    await panel.getByRole('button', { name: 'Send update for review', exact: true }).click();
    await expect(panel).toContainText('Ready for staff review');
    expect(profileWrites).toEqual([{ data: { version: 0, message: 'Fictional spelling correction.' }, csrf: 'fictional-test-token' }]);
    expect(f.writes).toHaveLength(0);
    await expect(page.getByRole('textbox', { name: 'New application note', exact: true })).toHaveValue('Unsaved fictional new answer.');
    expect(profileReads.filter(path => path.endsWith('/identity/'))).toHaveLength(1);
    await page.getByRole('region', { name: 'Identity correction requests', exact: true }).scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-identity-applicant.png' });
    await page.setViewportSize({ width: 320, height: 1000 }); await accessible(page);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});


test('optional email verification preserves an application draft across explicit confirmation in another tab', async ({ page, context }) => {
    let verified = false;
    const calls = [];
    const verification = async route => {
        const request = route.request();
        const path = new URL(request.url()).pathname;
        if (request.method() === 'POST') {
            calls.push(JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')));
            expect(request.headers()['x-csrf-token']).toBe('fictional-test-token');
            verified = true;
        }
        await route.fulfill({ json: { verified, required: true, delivery_enabled: true,
            destination_hint: 'f…@example.invalid', version: 1, state: verified ? 'verified' : 'sent', can_request: false } });
    };
    await context.route('**/portal/api/email-verification/**', verification);
    const f = await fixture(page, { verification });
    await openNewApplication(page);
    const panel = page.getByRole('region', { name: 'Verify your sign-in email', exact: true });
    const open = panel.getByRole('link', { name: 'Open email verification in a new tab', exact: true });
    await expect(open).toHaveAttribute('target', '_blank');
    const popup = page.waitForEvent('popup');
    await open.click();
    const confirmation = await popup;
    const privateToken = 'b'.repeat(64);
    await confirmation.goto('/portal/verify-email/#' + privateToken);
    await confirmation.getByRole('button', { name: 'Confirm my email', exact: true }).click();
    await expect(confirmation.getByRole('region', { name: 'Verify your sign-in email', exact: true }))
        .toContainText('Your current sign-in email is verified.');
    await page.bringToFront();
    await panel.getByRole('button', { name: 'Refresh verification status', exact: true }).click();
    await expect(panel).toContainText('Your current sign-in email is verified.');
    await expect(page.getByRole('textbox', { name: 'New application note', exact: true }))
        .toHaveValue('Unsaved fictional new answer.');
    expect(calls).toEqual([{ token: privateToken }]);
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect.poll(() => f.writes.length).toBe(1);
    expect(f.writes[0].answers).toEqual({ new_note: 'Unsaved fictional new answer.' });
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
    await confirmation.close();
});

test('a lost application reply locks the draft and rejects different answers or revoked access', async ({ page }) => {
    const { writes } = await fixture(page, { applications: [] });
    await openNewApplication(page);
    await page.route('**/submissions/', route => route.abort('failed'));
    let checks = 0;
    await page.route('**/sis/form-submissions/receipt/', route => {
        const request = route.request();
        expect(request.headers()['x-csrf-token']).toBe('fictional-test-token');
        expect(JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'))).toEqual({
            submission_id: receipt, person_id: person, expected: {
                form_id: formId, program_id: program, entry_term_id: term, answers: { new_note: 'Unsaved fictional new answer.' },
            },
        });
        return route.fulfill({ status: [409, 503, 403][checks++], json: {} });
    });
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    const check = page.getByRole('button', { name: 'Check saved application' });
    await expect(check).toBeVisible();
    const proceed = page.getByRole('button', { name: 'Continue to your application' });
    await expect(proceed).toBeDisabled();
    await expect(page.getByLabel('Choose your academic program')).toBeDisabled();
    await expect(page.getByLabel('When would you like to begin?')).toBeDisabled();
    await check.click();
    await expect(page.getByText(/saved application differs/)).toBeFocused();
    await check.press('Enter');
    await expect(page.getByText(/saved application differs/)).toBeFocused();
    await expect(page.getByRole('button', { name: 'Retry original submission' })).toBeHidden();
    await check.press('Enter');
    await expect(page.getByText(/Access has changed/)).toBeFocused();
    await expect(proceed).toBeEnabled();
    await expect(page.locator('.application-intake input')).toHaveCount(0);
    await expect(page.locator('main')).not.toContainText('Unsaved fictional new answer.');
    expect(writes).toHaveLength(0);
});

test('a submission retry sends the same reviewed answers and reference once', async ({ page }) => {
    const { writes } = await fixture(page, { applications: [] });
    await openNewApplication(page);
    let original;
    await page.route('**/submissions/', route => {
        original = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        return route.fulfill({ status: 503, json: {} });
    }, { times: 1 });
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByText(/Submission could not be confirmed/)).toBeFocused();
    await accessible(page);
    await page.getByRole('button', { name: 'Retry original submission' }).press('Enter');
    await expect(page.getByRole('heading', { name: 'Your applications', exact: true })).toBeVisible();
    expect(writes).toEqual([original]);
});

for (const reason of ['denied', 'different owner', 'mixed records']) {
    test('application status clears private drafts on ' + reason, async ({ page }) => {
        const state = await fixture(page, { refresh: route => {
            expect(route.request().headers()['x-profile-person']).toBe(person);
            if (reason === 'denied') return route.fulfill({ status: 403, json: {} });
            const item = { ...row(first, receipt, 'DIP.ART', 'Fictional other applicant'), person_id: id(77) };
            return route.fulfill({ json: { person_id: reason === 'mixed records' ? person : id(77), items: [item] } });
        } });
        await openNewApplication(page);
        await page.getByRole('button', { name: 'Refresh status', exact: true }).click();
        await expect(page.getByText(/We cleared this page because we could not verify the applicant/)).toBeFocused();
        await expect(page.getByRole('textbox', { name: 'New application note', exact: true })).toHaveCount(0);
        await expect(page.getByRole('table', { name: 'Your admissions applications' })).toHaveCount(0);
        await expect(page.getByText('Fictional other applicant')).toHaveCount(0);
        expect(state.writes).toEqual([]);
        expect(state.errors).toEqual([]);
    });
}

test('applicant pages past fifty records, retries a failed read and reopens retained answers beside a draft', async ({ page }) => {
    const applications = Array.from({ length: 50 }, (_, i) => row(id(100 - i), null, 'BS.SCI', 'Applied Science'));
    const nextAfter = applications.at(-1).id;
    const state = await fixture(page, { applications, nextAfter, refresh: (route, attempt) => {
        const url = new URL(route.request().url());
        expect(url.searchParams.get('after')).toBe(attempt < 3 ? nextAfter : null);
        if (attempt === 1) return route.fulfill({ status: 503, json: {} });
        return route.fulfill({ json: attempt === 2
            ? { person_id: person, items: [row(first, receipt, 'DIP.ART', 'Studio Arts')], next_after: null }
            : { person_id: person, items: applications, next_after: nextAfter } });
    } });
    await openNewApplication(page);
    const older = page.getByRole('button', { name: 'Older applications', exact: true });
    const list = page.getByRole('table', { name: 'Your admissions applications' });
    await older.click();
    await expect(page.getByText(/Status could not be refreshed/)).toBeVisible();
    await expect(list.getByRole('row')).toHaveCount(51);
    await older.press('Enter');
    await expect(page.getByRole('heading', { name: 'Your applications', exact: true })).toBeFocused();
    await expect(list.getByRole('row')).toHaveCount(2);
    await expect(older).toHaveCount(0);
    await list.getByRole('button', { name: /View answers for DIP.ART/ }).click();
    await expect(page.getByRole('heading', { name: 'Original Arts application' }).first()).toBeFocused();
    await page.getByRole('button', { name: 'Newer applications', exact: true }).click();
    await expect(older).toBeVisible();
    await expect(list.getByRole('row')).toHaveCount(51);
    await expect(page.getByRole('textbox', { name: 'New application note', exact: true })).toHaveValue('Unsaved fictional new answer.');
    expect(state.errors).toEqual([]);
    expect(state.writes).toEqual([]);
});

test('a version response from another submission clears the earlier answers', async ({ page }) => {
    await fixture(page, { answer: (route, path, count) => route.fulfill({ json: {
        ...record(first, count === 1 ? 'Fictional current plan.' : 'Fictional other submission.'),
        submission_id: count === 1 ? receipt : otherReceipt,
    } }) });
    await page.getByRole('button', { name: /View answers for DIP.ART/ }).click();
    const viewer = page.locator('.campus-application-answers');
    await expect(viewer).toContainText('Fictional current plan.');
    await viewer.locator('select').first().selectOption('?original=1');
    await expect(viewer.locator('select')).toHaveCount(0);
    await expect(viewer).toHaveCount(0);
    await expect(page.getByText(/could not verify the applicant/)).toBeFocused();
    await expect(page.locator('body')).not.toContainText('Fictional current plan.');
    await expect(page.locator('body')).not.toContainText('Fictional other submission.');
});

test('a receipt opens only the matching current application and ignores a read after the reference changes', async ({ page }) => {
    let release;
    const state = await fixture(page, { applications: [row(second, otherReceipt, 'SCI', 'Newer record')],
        refresh: async (route, attempt) => {
            expect(new URL(route.request().url()).searchParams.get('application')).toBe(first);
            if (attempt === 1) await new Promise(resolve => { release = resolve; });
            if (attempt === 3) return route.fulfill({ status: 503, json: { error: 'Fictional temporary read failure' } });
            return route.fulfill({ json: { person_id: person, next_after: null,
                items: [row(first, receipt, 'ART', attempt === 4 ? 'Refreshed target' : 'Updated target', 'accepted')] } });
        } });
    await openNewApplication(page);
    await page.route('**/sis/form-submissions/receipt/', route => route.fulfill({ json: {
        submission_id: receipt, id: first, program_code: 'EARLY', entry_term_code: '26/FA', recorded_at: '2026-06-01T00:00:00Z',
    } }));
    await page.getByText('Find submission receipt', { exact: true }).first().press('Enter');
    const input = page.getByRole('textbox', { name: 'Application submission reference' });
    const open = page.getByRole('button', { name: 'View this application', exact: true });
    const list = page.getByRole('table', { name: 'Your admissions applications' });
    await input.fill(receipt);
    await input.press('Enter');
    await open.click();
    await expect.poll(() => typeof release).toBe('function');
    await input.fill(otherReceipt);
    const done = page.waitForResponse('**/portal/api/applications/?application=*');
    release();
    await (await done).finished();
    await expect(page.getByText('Checking your application status…')).toHaveCount(0);
    await expect(list).toContainText('Newer record');
    await expect(open).toHaveCount(0);
    await input.fill(receipt);
    await input.press('Enter');
    await open.press('Enter');
    await expect(list).toContainText('Updated target');
    await expect(list).not.toContainText('Newer record');
    const refresh = page.getByRole('button', { name: 'Refresh status', exact: true });
    await refresh.press('Enter');
    await expect(page.getByText(/Status could not be refreshed/)).toBeVisible();
    await expect(list).toContainText('Updated target');
    await refresh.press('Enter');
    await expect(list).toContainText('Refreshed target');
    await expect(page.getByText(/Original program and entry term.*EARLY/)).toBeVisible();
    await expect(page.getByRole('textbox', { name: 'New application note', exact: true })).toHaveValue('Unsaved fictional new answer.');
    expect(state.reads).toEqual([]);
    expect(state.writes).toEqual([]);
    expect(state.errors).toEqual([]);
});

for (const kind of ['malformed', 'denied', 'wrong record', 'unavailable']) {
    test('an admissions update link never broadens its list on ' + kind, async ({ page }) => {
        const state = await fixture(page);
        const selectedReads = [];
        await page.route('**/portal/api/applications/**', route => {
            const url = new URL(route.request().url());
            selectedReads.push(url.searchParams.get('application'));
            if (kind === 'wrong record') return route.fulfill({ json: {
                person_id: person, items: [row(second, otherReceipt, 'SCI', 'Unrelated record')], next_after: null,
            } });
            return route.fulfill({ status: kind === 'denied' ? 403 : 503, json: { error: 'Fictional internal error.' } });
        });
        await page.goto('/portal/apply/?update=1#application-' + (kind === 'malformed' ? 'invalid' : first));
        await expect(page.getByText(/We could not open that application/)).toBeFocused();
        await expect(page.getByRole('table', { name: 'Your admissions applications' })).toHaveCount(0);
        await expect(page.getByRole('link', { name: 'Return to latest applications' })).toHaveAttribute('href', '/portal/apply/');
        await expect(page.locator('main')).not.toContainText('Fictional internal error.');
        expect(selectedReads).toEqual(kind === 'malformed' ? [] : [first]);
        expect(new URL(page.url()).hash).toBe('');
        expect(state.errors).toEqual([]);
    });
}

test('program searches and continuing the same intake preserve a draft until a confirmed switch', async ({ page }) => {
    const { writes, errors } = await fixture(page, { applications: [] });
    let loads = 0;
    page.on('request', request => { if (request.url().endsWith('/active/')) loads++; });
    await openNewApplication(page);
    const choice = page.getByLabel('Choose your academic program');
    const note = page.getByLabel('New application note');
    await page.route('**/portal/api/programs/?**', route => route.fulfill({ json: {
        items: [{ id: id(33), code: 'MATH', title: 'Fictional Mathematics', form_id: id(34) }], next_after: null,
    } }));
    await page.getByText('Search all academic programs', { exact: true }).click();
    await page.getByLabel('Program code or title').fill('math');
    await page.getByRole('button', { name: 'Find programs' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'matching programs loaded' })).toContainText('1');
    await expect(choice).toHaveValue(program);
    await page.getByRole('button', { name: 'Continue to your application' }).click();
    await expect(note).toHaveValue('Unsaved fictional new answer.');
    expect(loads).toBe(1);
    page.once('dialog', dialog => dialog.dismiss());
    await choice.selectOption(id(33));
    await expect(choice).toHaveValue(program);
    await expect(note).toHaveValue('Unsaved fictional new answer.');
    page.once('dialog', dialog => dialog.accept());
    await choice.selectOption(id(33));
    await expect(choice).toHaveValue(id(33));
    await expect(note).toHaveCount(0);
    expect(writes).toEqual([]);
    expect(errors).toEqual([]);
});

test('a changed account at fee preparation clears the applicant workspace before a draft opens', async ({ page }) => {
    const { writes, errors } = await fixture(page);
    await page.route('**/portal/api/service-fees/prepare/', route => {
        const quote = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        expect(quote).toEqual({ purpose: 'application', person_id: person, program_id: program, term_id: term });
        return route.fulfill({ status: 403, json: {} });
    });
    await page.getByLabel('Choose your academic program').selectOption(program);
    await page.getByLabel('When would you like to begin?').selectOption(term);
    await page.getByRole('button', { name: 'Continue to your application' }).click();
    const main = page.locator('#campus-service-content');
    await expect(main.getByRole('alert')).toBeFocused();
    await expect(main).not.toContainText('Studio Arts');
    await expect(main.locator('form')).toHaveCount(0);
    expect(writes).toEqual([]);
    expect(errors).toEqual([]);
});

test('a success reply for a different submission keeps the original answers available for an exact check', async ({ page }) => {
    const { errors } = await fixture(page, { applications: [] });
    await openNewApplication(page);
    let submissions = 0;
    await page.route('**/submissions/', route => {
        submissions++;
        return route.fulfill({ status: 201, json: { id: second, submission_id: otherReceipt, status: 'submitted' } });
    });
    await page.route('**/sis/form-submissions/receipt/', route => {
        const query = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        expect(query.submission_id).toBe(receipt);
        expect(query.expected.answers).toEqual({ new_note: 'Unsaved fictional new answer.' });
        return route.fulfill({ json: { id: first, submission_id: receipt, program_code: 'BS.CS', entry_term_code: '26/FA',
            recorded_at: '2026-02-04T15:00:00Z' } });
    });
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByText(/Submission could not be confirmed/)).toBeFocused();
    await expect(page.locator('.application-answer-review')).toContainText('Unsaved fictional new answer.');
    await page.getByRole('button', { name: 'Check saved application' }).press('Enter');
    await expect(page.locator('main')).toContainText('has been submitted');
    expect(submissions).toBe(1);
    expect(errors).toEqual([]);
});

test('program search retries the same page after a failed or repeated result without changing answers', async ({ page }) => {
    const { writes, errors } = await fixture(page, { applications: [] });
    await openNewApplication(page);
    const queries = [];
    const item = n => ({ id: id(n), code: 'ART.' + n, title: 'Fictional Art ' + n, form_id: id(31) });
    await page.route('**/portal/api/programs/?**', route => {
        queries.push(Object.fromEntries(new URL(route.request().url()).searchParams));
        if (queries.length === 1) return route.fulfill({ json: {
            items: Array.from({ length: 100 }, (_, i) => item(i + 40)), next_after: id(139),
        } });
        if (queries.length === 2) return route.fulfill({ status: 503, json: { error: 'Fictional private diagnostic.' } });
        if (queries.length === 3) return route.fulfill({ json: { items: [item(139)], next_after: null } });
        return route.fulfill({ json: { items: [item(140)], next_after: null } });
    });
    await page.getByText('Search all academic programs', { exact: true }).click();
    await page.getByLabel('Program code or title').fill('Art');
    await page.getByRole('button', { name: 'Find programs' }).click();
    const choice = page.getByLabel('Choose your academic program');
    const retry = page.getByRole('button', { name: 'Retry program search' });
    await page.getByRole('button', { name: 'Show more programs' }).press('Enter');
    for (let i = 0; i < 2; i++) {
        await expect(retry).toBeVisible();
        await expect(choice.locator('option')).toHaveCount(102);
        await expect(choice).toHaveValue(program);
        await expect(page.getByLabel('New application note')).toHaveValue('Unsaved fictional new answer.');
        await expect(page.locator('main')).not.toContainText('Fictional private diagnostic.');
        await retry.press('Enter');
    }
    await expect(choice.locator('option')).toHaveCount(103);
    await expect(choice).toHaveValue(program);
    await expect(page.getByLabel('New application note')).toHaveValue('Unsaved fictional new answer.');
    expect(queries).toEqual([{ q: 'Art' }, ...Array(3).fill({ q: 'Art', after: id(139) })]);
    expect(writes).toEqual([]);
    expect(errors).toEqual([]);
});

test('a delayed program page cannot change an application after the search was edited', async ({ page }) => {
    const { errors } = await fixture(page, { applications: [] });
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    await page.route('**/portal/api/programs/?**', async route => {
        const q = new URL(route.request().url()).searchParams.get('q');
        if (q === 'Art') await gate;
        return route.fulfill({ json: { items: [{
            id: q === 'Art' ? id(40) : id(41), code: q, title: 'Fictional ' + q, form_id: null,
        }], next_after: null } });
    });
    await page.getByText('Search all academic programs', { exact: true }).click();
    const search = page.getByLabel('Program code or title');
    const firstRequest = page.waitForRequest('**/portal/api/programs/?q=Art');
    await search.fill('Art');
    await search.press('Enter');
    await firstRequest;
    await search.fill('Math');
    await search.press('Enter');
    const choice = page.getByLabel('Choose your academic program');
    await expect(choice).toContainText('Fictional Math');
    const response = page.waitForResponse('**/portal/api/programs/?q=Art');
    release();
    await (await response).finished();
    await expect(choice).not.toContainText('Fictional Art');
    await expect(choice).toContainText('Fictional Math');
    expect(errors).toEqual([]);
});

for (const field of ['program_id', 'entry_term_id']) {
    test('next steps verifies a changed ' + field + ' without losing a new application draft', async ({ page }) => {
        const target = { ...row(first, receipt, 'DIP.ART', 'Studio Arts'), [field]: id(77) };
        const f = await fixture(page, {
            nextSteps: route => route.fulfill({ json: { application_id: first, program_id: target.program_id,
                entry_term_id: target.entry_term_id, office: 'Admissions', next_step: 'Fictional updated guidance',
                application_status: 'submitted', items: [] } }),
            refresh: route => {
                expect(new URL(route.request().url()).searchParams.get('application')).toBe(first);
                return route.fulfill({ json: { person_id: person, items: [target], next_after: null } });
            },
        });
        await openNewApplication(page);
        const open = page.getByRole('button', { name: /Next steps for DIP.ART/ });
        await open.press('Enter');
        const panel = page.getByRole('region', { name: 'Application next steps', exact: true });
        await expect(panel.getByRole('alert')).toBeFocused();
        await expect(panel).not.toContainText('Fictional updated guidance');
        await page.setViewportSize({ width: 320, height: 900 });
        await panel.getByRole('button', { name: 'Refresh this application' }).press('Enter');
        await expect(page.getByRole('heading', { name: 'Your applications', exact: true })).toBeFocused();
        await open.press('Enter');
        await expect(panel).toContainText('Fictional updated guidance');
        await expect(page.getByRole('textbox', { name: 'New application note', exact: true }))
            .toHaveValue('Unsaved fictional new answer.');
        expect(f.writes).toEqual([]);
        expect(f.errors).toEqual([]);
    });
}
