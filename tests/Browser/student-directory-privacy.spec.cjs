const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
const notice = page => page.getByRole('region', { name: 'Student directory privacy', exact: true });

async function fixture(page) {
    const state = { status: 'restricted', failure: null, calls: [], errors: [], hold: null };
    const names = { [id(1)]: 'Fictional Alpha <script>', [id(2)]: 'Fictional Beta' };
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        state.calls.push(path);
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/students/') result.items = [1, 2].map(n => ({ id: id(n),
            given_name: names[id(n)], family_name: 'Example', institutional_id: `F-${n}`, active: true }));
        else if (path.endsWith('/directory-privacy/')) {
            const student = path.split('/')[3];
            if (student === id(1) && state.hold) await state.hold;
            if (state.failure && student === id(1)) return route.fulfill({ status: state.failure,
                json: { error: 'Fictional private upstream detail that must never be displayed.' } });
            result = { student_id: state.mismatch ? id(99) : student, name: names[student],
                institutional_id: student === id(1) ? 'F-1' : 'F-2', status: student === id(1) ? state.status : 'none_recorded',
                directory_sharing_restricted: true, as_of: '2026-08-10', timezone: 'America/Los_Angeles' };
        } else if (path.endsWith('/record/')) {
            const student = path.split('/')[3];
            result = { id: student, person_id: id(3), given_name: names[student], family_name: 'Example',
                institutional_id: student === id(1) ? 'F-1' : 'F-2', active: true,
                primary_program: { code: 'FICT', title: 'Fictional program' }, entry_term: { code: '26/FA' }, revision: 'a'.repeat(64) };
        } else if (path.endsWith('/activity/history/')) result = { student_id: path.split('/')[3], person_id: id(3), active: true, items: [], next_cursor: null, today: '2026-08-10', version: 0, history_recorded: false, earlier_history_unknown: true };
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/workspace/students/');
    expect(state.errors).toEqual([]);
    await page.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await page.getByLabel('Search this workspace', { exact: true }).press('Enter');
    return state;
}

async function open(page, name = 'Fictional Alpha <script> Example') {
    await page.getByRole('button', { name, exact: true }).click();
    await expect(notice(page)).toBeVisible();
}

test('a verified FERPA notice survives student task navigation and keeps general directory privacy distinct', async ({ page }) => {
    const state = await fixture(page); await open(page);
    await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    await expect(notice(page)).toContainText('Fictional Alpha <script>');
    await expect(notice(page).locator('script')).toHaveCount(0);
    await expect(notice(page)).toContainText('separate person-directory privacy setting is restricted');
    await recordAction(page, 'Change student activity');
    await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    state.status = 'none_recorded';
    const refresh = notice(page).getByRole('button', { name: 'Refresh privacy status', exact: true });
    await refresh.focus(); await page.keyboard.press('Enter');
    await expect(notice(page)).toContainText('No current FERPA directory restriction is recorded');
    await expect(notice(page)).toContainText('Education records remain private');
    await expect(refresh).toBeFocused();
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    const result = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(state.errors).toEqual([]);
});

for (const [status, text] of [['needs_review', 'FERPA-coded restriction needs history review'],
    ['not_current', 'FERPA-coded restriction is not active today']]) test(`${status} is described without a false release permission`, async ({ page }) => {
    const state = await fixture(page); state.status = status; await open(page);
    await expect(notice(page)).toContainText(text);
    await expect(notice(page)).toContainText('does not grant disclosure permission');
    expect(state.errors).toEqual([]);
});

for (const failure of [403, 404, 503]) test(`privacy status ${failure} clears earlier identity and does not display upstream details`, async ({ page }) => {
    const state = await fixture(page); await open(page);
    await expect(notice(page)).toContainText('Fictional Alpha');
    state.failure = failure;
    await notice(page).getByRole('button', { name: 'Refresh privacy status', exact: true }).click();
    await expect(notice(page)).toContainText(failure === 503 ? 'Privacy status is unavailable' : 'no longer available');
    await expect(notice(page)).not.toContainText('Fictional Alpha');
    await expect(notice(page)).not.toContainText('upstream detail');
    expect(state.errors).toEqual([]);
});

test('a mismatched status response cannot identify a different student in the current header', async ({ page }) => {
    const state = await fixture(page); state.mismatch = true; await open(page);
    await expect(notice(page)).toContainText('Privacy status is unavailable');
    await expect(notice(page)).not.toContainText('Fictional Alpha');
    expect(state.errors).toEqual([]);
});

for (const failure of [null, 403]) test(`a delayed ${failure || 'successful'} privacy reply cannot overwrite the next student`, async ({ page }) => {
    const state = await fixture(page);
    let release; state.hold = new Promise(resolve => { release = resolve; });
    await open(page);
    await expect.poll(() => state.calls.some(path => path.endsWith('/directory-privacy/'))).toBe(true);
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);
    await open(page, 'Fictional Beta Example');
    await expect(notice(page)).toContainText('Fictional Beta');
    const finished = page.waitForEvent('requestfinished', { predicate: request =>
        new URL(request.url()).pathname === `/sis/students/${id(1)}/directory-privacy/` });
    state.failure = failure; release(); state.hold = null;
    await finished;
    await expect(notice(page)).toContainText('Fictional Beta');
    await expect(notice(page)).not.toContainText('Fictional Alpha');
    expect(state.errors).toEqual([]);
});

test('retired or unverified directory controls cannot open a student task or refresh another notice', async ({ page }) => {
    const state = await fixture(page);
    await open(page);
    const manage = notice(page).getByRole('button', { name: 'Received directory requests', exact: true });
    await expect(manage).toBeEnabled();
    const previous = await notice(page).locator('button').elementHandles();
    state.failure = 403;
    await notice(page).getByRole('button', { name: 'Refresh privacy status', exact: true }).click();
    await expect(notice(page)).toContainText('no longer available');
    const title = await page.locator('#drawer-title').innerText();
    await manage.evaluate(control => { control.disabled = false; control.click(); });
    await expect(page.locator('#drawer-title')).toHaveText(title);
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await open(page, 'Fictional Beta Example');
    await expect(notice(page)).toContainText('Fictional Beta');
    const before = state.calls.length;
    for (const control of previous) {
        await control.evaluate(button => {
            document.body.append(button);
            button.disabled = false;
            button.click();
            button.remove();
        });
    }
    await expect(notice(page)).toContainText('Fictional Beta');
    await expect(page.locator('#drawer-title')).toContainText('Fictional Beta');
    expect(state.calls.slice(before).filter(path => path.includes(id(1)))).toEqual([]);
    expect(state.errors).toEqual([]);
});

test('a response for another student cannot open a record or start linked reads', async ({ page }) => {
    const state = await fixture(page);
    await page.route('**/students/*/record/', route => route.fulfill({ json: {
        id: id(2), person_id: id(3), given_name: 'Private unrelated name', family_name: 'Example',
        institutional_id: 'PRIVATE-ID', active: true,
    }}));
    await page.getByRole('button', { name: 'Fictional Alpha <script> Example', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Student record unavailable');
    await expect(page.locator('#record-drawer')).not.toContainText(/Private unrelated|PRIVATE-ID|Fictional Alpha/);
    expect(state.calls.filter(path => /\/(directory-privacy|programs)\/$/.test(path))).toEqual([]);
    expect(state.errors).toEqual([]);
});

test('a failed registration continuation keeps the first page and loses the whole record on denial', async ({ page }) => {
    const state = await fixture(page);
    const cursors = [];
    await page.route('**/context/enrollments/*/', async route => {
        const { after } = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        cursors.push(after);
        if (cursors.length === 2) return route.fulfill({ status: 503, json: { error: 'Private error' } });
        if (cursors.length === 3) return route.fulfill({ status: 403, json: { error: 'Private error' } });
        await route.fulfill({ json: { items: [{ id: id(30), section_id: id(31), course_code: 'FICT.101',
            section_code: 'Fictional first section', status: 'A' }], next_after: id(30) } });
    });
    await open(page);
    const drawer = page.locator('#record-drawer');
    const change = await drawer.getByRole('button', { name: 'Change section', exact: true }).elementHandle();
    await drawer.getByRole('button', { name: 'Load more registrations' }).click();
    await expect(drawer).toContainText('The requested registrations could not be loaded');
    await expect(drawer).toContainText('Fictional first section');
    await drawer.getByRole('button', { name: 'Retry registration list' }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Student record unavailable');
    await expect(drawer).not.toContainText(/Fictional Alpha|Fictional first section|Private error|F-1/);
    await expect(drawer.locator('.record-task-content button')).toHaveCount(0);
    await change.evaluate(button => button.click());
    await expect(page.locator('#drawer-title')).toHaveText('Student record unavailable');
    expect(cursors).toEqual(['', id(30), id(30)]);
    expect(state.errors).toEqual([]);
});

test('student search checks only the chosen row and clears the notice before opening another record', async ({ page }) => {
    const state = await fixture(page);
    const results = page.locator('#directory-results');
    const check = results.getByRole('button', { name: /^Check directory privacy for Fictional Alpha/ });
    await expect(check).toBeVisible();
    const reads = () => state.calls.filter(path => path.endsWith('/directory-privacy/'));
    expect(reads()).toEqual([]);
    await check.press('Enter');
    await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    await expect(notice(page).locator('script')).toHaveCount(0);
    await results.getByRole('button', { name: 'Close privacy notice' }).press('Enter');
    await expect(check).toBeFocused();
    await check.press('Enter');
    await expect(notice(page)).toContainText('Fictional Alpha');
    await open(page, 'Fictional Beta Example');
    await expect(notice(page)).toContainText('Fictional Beta');
    await expect(results).not.toContainText('FERPA directory restriction recorded');
    expect(reads()).toEqual([1, 1, 2].map(n => '/sis/students/' + id(n) + '/directory-privacy/'));
    expect(state.errors).toEqual([]);
});

test('lost access on a continuation clears student results, search and outstanding privacy reads', async ({ page }) => {
    const state = await fixture(page);
    const results = page.locator('#directory-results');
    const search = page.getByLabel('Search this workspace', { exact: true });
    let calls = 0;
    await page.route('**/sis/ui/data/students/', route => {
        if (calls++) return route.fulfill({ status: 403, json: { error: 'Fictional private diagnostic' } });
        return route.fulfill({ json: { items: [{ id: id(1), given_name: 'Fictional', family_name: 'Alpha',
            institutional_id: 'F-1', active: true }], next_after: id(1) } });
    });
    await search.fill('Alpha');
    await search.press('Enter');
    const more = page.locator('#directory-more');
    await expect(more).toBeVisible();
    let release;
    state.hold = new Promise(resolve => { release = resolve; });
    await results.getByRole('button', { name: /^Check directory privacy for Fictional Alpha/ }).press('Enter');
    await expect.poll(() => state.calls.some(path => path.endsWith('/directory-privacy/'))).toBe(true);
    await more.press('Enter');
    await expect(results.getByRole('alert')).toBeFocused();
    const done = page.waitForEvent('requestfinished', { predicate: req => req.url().endsWith('/directory-privacy/') });
    release();
    await done;
    await expect(search).toHaveValue('');
    await expect(results).not.toContainText('Fictional');
    await expect(notice(page)).toHaveCount(0);
    await expect(more).toBeHidden();
    expect(state.errors).toEqual([]);
});

for (const scenario of ['wrong person', 'wrong student link', 'multiple students', 'no student duty']) {
    test('person notices refuse to guess a student for ' + scenario, async ({ page }) => {
        const queries = [];
        const person = id(3);
        await page.route('**/sis/**', async route => {
            const path = new URL(route.request().url()).pathname;
            let result = { items: [], next_after: null };
            if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
            if (path === '/sis/ui/data/people/') result.items = [
                { id: person, given_name: 'Fictional', family_name: 'Example', institutional_id: 'F-1' },
            ];
            if (path === '/sis/ui/people/' + person + '/') {
                const students = [{ id: id(1), person_id: scenario === 'wrong student link' ? id(99) : person }];
                if (scenario === 'multiple students') students.push({ id: id(2), person_id: person });
                result = { person: { id: { value: scenario === 'wrong person' ? id(99) : person },
                    givenName: 'Fictional', familyName: 'Example', institutionalId: { value: 'F-1' } }, students };
            }
            if (path.endsWith('/directory-privacy/')) queries.push(path);
            if (path.endsWith('/contact/')) result = { person_id: person, preferred_name: '', address: '', phone: '',
                mailing_managed: false, version: 0 };
            await route.fulfill({ json: result });
        });
        await page.goto(scenario === 'no student duty' ? '/admin/person-contact-fixture/' : '/admin/');
        await page.locator('.workspace-nav-link[data-workspace="people"]').click();
        const search = page.getByLabel('Search this workspace', { exact: true });
        await search.fill('Fictional'); await search.press('Enter');
        await page.getByRole('button', { name: 'Fictional Example', exact: true }).click();
        if (scenario.startsWith('wrong')) {
            await expect(page.locator('#drawer-title')).toHaveText('Student record unavailable');
            await expect(page.locator('#drawer-body')).not.toContainText('Fictional');
            await expect(page.getByRole('button', { name: 'Contact information', exact: true })).toHaveCount(0);
        } else {
            await page.getByRole('button', { name: 'Contact information', exact: true }).click();
            await expect(page.getByLabel('Phone number', { exact: true })).toBeVisible();
            if (scenario === 'multiple students') await expect(notice(page)).toContainText('Privacy status is unavailable');
            else await expect(notice(page)).toHaveCount(0);
        }
        expect(queries).toEqual([]);
    });
}
