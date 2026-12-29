const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

const id = n => String(n).padStart(26, '0');
const review = id(1), student = id(2), person = id(3), good = id(4), academic = id(5), operation = id(6);
const item = { id: review, student_id: student, person_id: person, given_name: 'Alex', family_name: 'Example',
    institutional_id: 'FICT.001', program_code: 'FICT.BS', status: 'open',
    original: { code: 'GOOD', title: 'Fictional good standing' },
    outcome: { status: 'proposed', code: 'REVIEW', title: 'Fictional academic review' },
    original_gpa_milli: 3000, corrected_gpa_milli: 1000, opened_at: '2026-12-29T16:00:00+00:00',
    resolved_at: null, resolved: null };

function detail(overrides = {}) {
    return { id: review, version: 1, status: 'open', student_id: student, person_id: person, pursuit_id: id(7),
        program: { id: id(8), code: 'FICT.BS', title: 'Fictional Science' }, pursuit_closed: false,
        standing_version: 1,
        period: { code: 'GOOD', title: 'Fictional good standing', starts_on: '2026-08-01', ends_on: null },
        original: { code: 'GOOD', title: 'Fictional good standing', gpa_milli: 3000, gpa_credits_milli: 6000,
            calculated_on: '2026-12-01' },
        earlier_review: null, corrected: { gpa_milli: 1000, gpa_credits_milli: 6000 },
        policy: { version: 1, basis: 'cumulative', term_code: null },
        outcome: { status: 'proposed', code: 'REVIEW', title: 'Fictional academic review' },
        opened_at: '2026-12-29T16:00:00+00:00', refreshed_at: '2026-12-29T16:00:00+00:00', resolved_at: null,
        resolved: null, can_resolve: true, can_change: true, change_unavailable: null, new_operation: operation,
        definitions: [{ id: good, code: 'GOOD', title: 'Fictional good standing' },
            { id: academic, code: 'REVIEW', title: 'Fictional academic review' }], ...overrides };
}

async function setup(page, options = {}) {
    const s = { calls: [], errors: [], current: options.current ?? detail() };
    page.on('pageerror', e => s.errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : null;
        s.calls.push({ path, method: req.method(), data, csrf: req.headers()['x-csrf-token'], query: url.search });
        const json = (body, status = 200) => route.fulfill({ status, json: body,
            headers: { 'Cache-Control': 'private, no-store' } });
        if (path === '/sis/ui/metrics/') return json({ cards: [], intake: [], pipeline: [], queue: [] });
        if (path === '/sis/standing/correction-reviews/') {
            const status = url.searchParams.get('status');
            return json({ status, offset: 0, next_offset: null, items: status === 'open' ? [item] : [] });
        }
        if (path.endsWith('/keep/') || path.endsWith('/change/')) {
            if (options.stale) return json({ error: 'Reload.' }, 409);
            const changed = path.endsWith('/change/');
            s.current = detail({ version: 2, status: 'kept', can_resolve: false,
                new_operation: undefined, definitions: [], resolved_at: '2026-12-29T17:00:00+00:00',
                ...(changed ? { status: 'changed', standing_version: 2,
                    period: { code: 'REVIEW', title: 'Fictional academic review', starts_on: '2026-08-01', ends_on: null },
                    resolved: { code: 'REVIEW', title: 'Fictional academic review' } }
                    : { resolved: { code: 'GOOD', title: 'Fictional good standing' } }) });
            return json(s.current);
        }
        if (path === `/sis/standing/correction-reviews/${review}/`) return json(s.current);
        return json({ items: [], next_after: null });
    });
    await page.goto('/admin/workspace/students/');
    await page.getByRole('button', { name: 'Standing reviews', exact: true }).click();
    return s;
}

async function accessible(page) {
    const result = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
    const layout = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
    expect(layout.scroll).toBeLessThanOrEqual(layout.width);
}

const region = page => page.getByRole('region', { name: 'Standing reviews' });

test('staff change a reviewed standing with a reason, and the original stays in history', async ({ page }) => {
    const s = await setup(page);
    const r = region(page);
    const list = r.getByRole('table', { name: 'Standing reviews, page 1' });
    await expect(list).toContainText('Alex Example');
    await expect(list).toContainText('3.000 → 1.000');
    await accessible(page);
    await list.getByRole('button', { name: 'Review' }).click();
    await expect(r.getByRole('heading', { name: 'Standing review for Alex Example' })).toBeFocused();
    await expect(r.getByText(/Fictional good standing \(GOOD\), from a GPA of 3\.000/)).toBeVisible();
    await expect(r.getByText('GPA 1.000 over 6 GPA credits.')).toBeVisible();
    await expect(r.getByText(/standing policy used for the original decision \(version 1, cumulative GPA\)/)).toBeVisible();
    await expect(r.getByText('That policy now gives: Fictional academic review (REVIEW).')).toBeVisible();
    await accessible(page);
    await r.getByLabel('Change the standing to').check();
    await expect(r.getByLabel('New standing')).toHaveValue(academic);
    await r.getByRole('button', { name: 'Record decision' }).click();
    await expect(r.getByRole('alert')).toHaveText('Enter a reason.');
    await expect(r.getByLabel('Reason')).toHaveAttribute('aria-invalid', 'true');
    await r.getByLabel('Reason').fill('Fictional: the corrected grade places this term in review.');
    await r.getByRole('button', { name: 'Record decision' }).click();
    await expect(r.getByText('The standing was changed. The original decision stays in the standing history.')).toBeVisible();
    await expect(r.getByText('Changed to Fictional academic review (REVIEW)')).toBeVisible();
    const save = s.calls.find(c => c.method === 'POST');
    expect(save.path).toBe(`/sis/standing/correction-reviews/${review}/change/`);
    expect(save.data).toEqual({ version: 1, reason: 'Fictional: the corrected grade places this term in review.',
        operation_id: operation, standing_version: 1, definition_id: academic });
    expect(save.csrf).toBeTruthy();
    await expect(r.getByRole('button', { name: 'Record decision' })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

test('keeping the earlier standing at 320 pixels sends no new standing', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    const s = await setup(page);
    const r = region(page);
    await r.getByRole('button', { name: 'Review', exact: true }).click();
    await expect(r.getByLabel('New standing')).toBeDisabled();
    await r.getByLabel('Reason').fill('Fictional: the office confirmed the earlier standing.');
    await accessible(page);
    await r.getByRole('button', { name: 'Record decision' }).click();
    await expect(r.getByText('The earlier standing was kept.')).toBeVisible();
    const save = s.calls.find(c => c.method === 'POST');
    expect(save.path).toBe(`/sis/standing/correction-reviews/${review}/keep/`);
    expect(save.data).toEqual({ version: 1, reason: 'Fictional: the office confirmed the earlier standing.',
        operation_id: operation });
    await accessible(page);
    expect(s.errors).toEqual([]);
});

test('a stale review is announced and staff without the correction duty see it read-only', async ({ page }) => {
    const s = await setup(page, { stale: true });
    const r = region(page);
    await r.getByRole('button', { name: 'Review', exact: true }).click();
    await r.getByLabel('Reason').fill('Fictional reason.');
    await r.getByRole('button', { name: 'Record decision' }).click();
    await expect(r.getByRole('alert')).toHaveText('This review or the student\'s standing changed first. Reload it and review it again.');
    s.current = detail({ pursuit_closed: true, can_resolve: false, can_change: false,
        change_unavailable: 'closed_program_needs_correct_permission', definitions: [], new_operation: undefined });
    await r.getByRole('button', { name: 'Back to reviews' }).click();
    await r.getByRole('button', { name: 'Review', exact: true }).click();
    await expect(r.getByText(/belongs to a program the student has left\. Resolving it is a historical correction/)).toBeVisible();
    await expect(r.getByLabel('Change the standing to')).toHaveCount(0);
    await expect(r.getByLabel('Reason')).toHaveCount(0);
    await r.getByRole('button', { name: 'Back to reviews' }).click();
    await r.getByRole('button', { name: 'Resolved reviews' }).click();
    await expect(r.getByText('No reviews have been resolved yet.')).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('a program that is no longer the main one offers only Keep, with the reason explained', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    const s = await setup(page, { current: detail({ can_change: false, change_unavailable: 'not_primary_program',
        definitions: [] }) });
    const r = region(page);
    await r.getByRole('button', { name: 'Review', exact: true }).click();
    await expect(r.getByLabel('Change the standing to')).toHaveCount(0);
    await expect(r.getByLabel('New standing')).toHaveCount(0);
    const keep = r.getByLabel('Keep the earlier standing');
    await expect(keep).toBeChecked();
    await expect(keep).toHaveAccessibleDescription(/no longer the student's main program, so it can't be changed here/);
    await accessible(page);
    await r.getByLabel('Reason').fill('Fictional: kept for the earlier program.');
    await r.getByRole('button', { name: 'Record decision' }).click();
    await expect(r.getByText('The earlier standing was kept.')).toBeVisible();
    const save = s.calls.find(c => c.method === 'POST');
    expect(save.path).toBe(`/sis/standing/correction-reviews/${review}/keep/`);
    expect(save.data).toEqual({ version: 1, reason: 'Fictional: kept for the earlier program.', operation_id: operation });
    expect(s.errors).toEqual([]);
});
