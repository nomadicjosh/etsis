const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

const id = n => String(n).padStart(26, '0');
const term = id(1), student = id(2), person = id(3);
const period = { id: term, code: 'FICT.FALL', name: 'Fictional Fall', starts_on: '2026-08-01', ends_on: '2026-12-20' };

function view(overrides = {}) {
    return { term: period, census_on: null, version: 0, can_edit: true, locked: false, snapshot: null, counts: [],
        items: [], offset: 0, next_offset: null, ...overrides };
}

const recorded = view({
    census_on: '2026-08-20', version: 1, locked: true,
    snapshot: { status: 'complete', census_on: '2026-08-20', census_at: '2026-08-21T00:00:00-07:00',
        timezone: 'America/Los_Angeles', started_at: '2026-08-21 07:01:00', completed_at: '2026-08-21 07:03:00',
        headcount: 1 },
    counts: [{ status: 'counted', classification_code: 'FULL', classification_title: 'Full time', students: 1 },
        { status: 'needs_review', classification_code: null, classification_title: null, students: 1 }],
    items: [{ student_id: student, person_id: person, institutional_id: 'FICT.001', given_name: 'Alex',
        family_name: 'Example', program_code: 'FICT.BS', status: 'counted', credits_milli: 12000,
        enrollment_count: 4, classification_code: 'FULL', classification_title: 'Full time' },
    { student_id: id(4), person_id: id(5), institutional_id: 'FICT.002', given_name: 'Sam', family_name: 'Sample',
        program_code: null, status: 'needs_review', credits_milli: null, enrollment_count: 1,
        classification_code: null, classification_title: null }],
});

async function setup(page, options = {}) {
    const s = { calls: [], errors: [], current: options.current ?? view() };
    page.on('pageerror', e => s.errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : null;
        s.calls.push({ path, method: req.method(), data, csrf: req.headers()['x-csrf-token'], query: url.search });
        const json = (body, status = 200) => route.fulfill({ status, json: body,
            headers: { 'Cache-Control': 'private, no-store' } });
        if (path === '/sis/ui/metrics/') return json({ cards: [], intake: [], pipeline: [], queue: [] });
        if (path === '/sis/census/terms/') {
            return json({ search: url.searchParams.get('search') ?? '', offset: 0, next_offset: null,
                items: [{ ...period, census_on: s.current.census_on }] });
        }
        if (path === `/sis/census/terms/${term}/` && req.method() === 'POST') {
            if (options.stale) return json({ error: 'Reload.' }, 409);
            if (data.census_on === '2026-12-25') {
                return json({ error: 'Invalid', fields: [{ field: 'census_on',
                    message: 'The census date must fall within the term.' }] }, 422);
            }
            s.current = view({ census_on: data.census_on ?? null, version: s.current.version + 1 });
            return json(s.current);
        }
        if (path === `/sis/census/terms/${term}/`) return json(s.current);
        return json({ items: [], next_after: null });
    });
    await page.goto('/admin/workspace/students/');
    await page.getByRole('button', { name: 'Census enrollment', exact: true }).click();
    return s;
}

async function accessible(page) {
    const result = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
    const layout = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
    expect(layout.scroll).toBeLessThanOrEqual(layout.width);
}

const region = page => page.getByRole('region', { name: 'Census enrollment' });

test('staff set a census date within the term with the reviewed version', async ({ page }) => {
    const s = await setup(page);
    const r = region(page);
    await expect(r.getByRole('table', { name: 'Terms, newest first' })).toBeVisible();
    await accessible(page);
    await r.getByRole('button', { name: 'Open' }).click();
    await expect(r.getByRole('heading', { name: 'Fictional Fall (FICT.FALL)' })).toBeFocused();
    await expect(r.getByText('No census date is set, so no census will be recorded.')).toBeVisible();
    const date = r.getByLabel('Census date');
    await expect(date).toHaveAttribute('min', '2026-08-01');
    await expect(date).toHaveAttribute('max', '2026-12-20');
    await accessible(page);
    await date.fill('2026-08-20');
    await r.getByRole('button', { name: 'Save census date' }).click();
    await expect(r.getByText('Census date saved.')).toBeVisible();
    await expect(r.getByText('Waiting for the census day to end.')).toBeVisible();
    const save = s.calls.find(c => c.method === 'POST');
    expect(save.data).toEqual({ version: 0, census_on: '2026-08-20' });
    expect(save.csrf).toBeTruthy();
    await r.getByRole('button', { name: 'Clear census date' }).click();
    await expect(r.getByText('No census date is set, so no census will be recorded.')).toBeVisible();
    expect(s.calls.filter(c => c.method === 'POST').at(-1).data).toEqual({ version: 1 });
    expect(s.errors).toEqual([]);
});

test('a stale or invalid census date is announced without changing the view', async ({ page }) => {
    const s = await setup(page, { stale: true });
    const r = region(page);
    await r.getByRole('button', { name: 'Open' }).click();
    await r.getByLabel('Census date').fill('2026-08-20');
    await r.getByRole('button', { name: 'Save census date' }).click();
    await expect(r.getByRole('alert')).toHaveText('Someone else changed this census date first. Reload it and review it again.');
    await expect(r.getByLabel('Census date')).toHaveAttribute('aria-invalid', 'true');
    expect(s.errors).toEqual([]);
});

test('the recorded census shows counts and a minimal student list that reflows at 320 pixels', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    const s = await setup(page, { current: recorded });
    const r = region(page);
    await r.getByRole('button', { name: 'Open' }).click();
    await expect(r.getByText('This term\'s census enrollment has been recorded, so its census date can no longer change.')).toBeVisible();
    await expect(r.getByLabel('Census date')).toHaveCount(0);
    await expect(r.getByText(/Recorded at the end of 2026-08-20 \(.*Pacific Daylight Time\)/)).toBeVisible();
    await expect(r.getByText('Headcount: 1 students')).toBeVisible();
    await expect(r.getByRole('table', { name: 'Students by load at the census' })).toContainText('Full time');
    const list = r.getByRole('table', { name: 'Census enrollment, page 1' });
    await expect(list).toContainText('Alex Example');
    await expect(list).toContainText('12');
    await expect(list).toContainText('Needs review');
    await expect(r.getByText(/Needs review means/)).toBeVisible();
    await accessible(page);
    await list.getByRole('button', { name: 'Privacy notice' }).first().click();
    await expect.poll(() => s.calls.some(c => c.path === `/sis/students/${student}/directory-privacy/`)).toBeTruthy();
    expect(s.errors).toEqual([]);
});

test('staff without term setup duty see the census read-only', async ({ page }) => {
    await setup(page, { current: view({ can_edit: false, census_on: '2026-08-20', version: 1 }) });
    const r = region(page);
    await r.getByRole('button', { name: 'Open' }).click();
    await expect(r.getByText('Changing a census date needs the term setup duty.')).toBeVisible();
    await expect(r.getByLabel('Census date')).toHaveCount(0);
});
