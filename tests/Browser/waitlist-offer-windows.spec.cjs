const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { staffFixture, defaults, id } = require('./support/staff-waitlist-fixture.cjs');

/* Per-term waitlist seat offer windows: fictional terms, sections and deadlines only. */
test.use({ timezoneId: 'America/Los_Angeles' });

async function accessible(page) {
    const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}

test('the registrar publishes term offer window steps through review with keyboard reordering', async ({ page }) => {
    const term = id(91), publication = id(92), sent = [], errors = [];
    let published = null;
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const input = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        if (input) sent.push({ path, input, csrf: route.request().headers()['x-csrf-token'] });
        let data = { items: [], next_after: null };
        if (path.includes('/ui/metrics/')) data = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path.includes('/ui/data/terms/')) data = { items: [{ id: term, code: '26/FA', starts_on: '2026-08-24',
            ends_on: '2026-12-18' }], next_after: null };
        const definition = steps => ({ term_id: term, term_code: '26/FA', timezone: 'America/Los_Angeles', steps });
        if (path.endsWith('/waitlist-offer-windows/')) data = published
            ? { term: { id: term, code: '26/FA' }, definition: published, version: 1, published: true,
                timezone: 'America/Los_Angeles', publication_id: publication,
                current_step: { step: 1, offer_hours: published.steps[0].offer_hours, starts_at: null } }
            : { term: { id: term, code: '26/FA' }, definition: null, version: 0, published: false,
                timezone: 'America/Los_Angeles' };
        if (path.endsWith('/waitlist-offer-windows/review/')) data = { definition: definition(input.steps), version: 1,
            publication_id: publication, reason: input.reason.trim(), review_token: 'fictional-sealed-review' };
        if (path.endsWith('/waitlist-offer-windows/publish/')) {
            published = definition(sent.find(item => item.path.endsWith('/review/')).input.steps);
            data = { publication_id: publication, version: 1, definition: published };
        }
        if (path.endsWith('/waitlist-offer-windows/page/'))
            data = { term_id: term, cursor: null, through_version: 0, items: [], next_cursor: null };
        await route.fulfill({ json: data, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="courses"]').click();
    await page.getByRole('link', { name: 'Terms', exact: true }).click();
    await page.getByRole('button', { name: '26/FA', exact: true }).click();
    await page.getByRole('button', { name: 'Waitlist seat offers', exact: true }).click();
    await expect(page.getByText(/No seat offer windows are published for this term/)).toBeVisible();
    await expect(page.locator('#waitlist-offer-step-1-hours')).toHaveValue('48');
    await expect(page.locator('#waitlist-offer-step-1-start')).toHaveCount(0);
    await page.getByRole('button', { name: 'Add step', exact: true }).click();
    await expect(page.locator('#waitlist-offer-step-2-hours')).toBeFocused();
    await page.locator('#waitlist-offer-step-2-hours').fill('4');
    await page.locator('#waitlist-offer-step-2-start').fill('2026-08-31T09:00');
    await page.getByRole('button', { name: 'Add step', exact: true }).click();
    await page.locator('#waitlist-offer-step-3-hours').fill('24');
    await page.locator('#waitlist-offer-step-3-start').fill('2026-08-24T08:00');
    // Keyboard reordering keeps focus on the moved control and announces it.
    await page.locator('#waitlist-offer-step-3-up').focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('#waitlist-offer-step-2-hours')).toHaveValue('24');
    await expect(page.locator('#waitlist-offer-step-2-up')).toBeFocused();
    await expect(page.getByText('Step moved to position 2.', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Add step', exact: true }).click();
    await page.locator('#waitlist-offer-step-4-hours').fill('1');
    await page.getByRole('button', { name: 'Remove step', exact: true }).nth(3).click();
    await expect(page.locator('#waitlist-offer-step-4-hours')).toHaveCount(0);
    await page.getByLabel('Reason for publication').fill('Fictional shorter offers near term start.');
    await page.getByRole('button', { name: 'Seat offer window history', exact: true }).click();
    await expect(page.getByText('No published seat offer windows.', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Back to seat offer windows', exact: true }).click();
    await expect(page.locator('#waitlist-offer-step-3-hours')).toHaveValue('4');
    await expect(page.getByLabel('Reason for publication')).toHaveValue('Fictional shorter offers near term start.');
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.getByRole('button', { name: 'Review seat offer windows', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Review seat offer windows', exact: true })).toBeVisible();
    await expect(page.getByText('From the start: 48-hour offers', { exact: true })).toBeVisible();
    await expect(page.getByText(/: 24-hour offers$/)).toBeVisible();
    await page.getByRole('button', { name: 'Publish seat offer windows', exact: true }).click();
    await expect.poll(() => sent.filter(item => item.path.endsWith('/publish/')).length).toBe(1);
    const review = sent.find(item => item.path.endsWith('/review/')).input;
    expect(review.steps).toEqual([
        { offer_hours: 48 },
        { offer_hours: 24, starts_at: '2026-08-24T15:00:00Z' },
        { offer_hours: 4, starts_at: '2026-08-31T16:00:00Z' },
    ]);
    expect(review.version).toBe(0);
    expect(sent.every(item => item.csrf === 'fictional-test-token')).toBe(true);
    expect(errors).toEqual([]);
});

test('out-of-order step starts are not reviewed', async ({ page }) => {
    const term = id(91), sent = [];
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        if (route.request().postData()) sent.push(path);
        let data = { items: [], next_after: null };
        if (path.includes('/ui/metrics/')) data = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path.includes('/ui/data/terms/')) data = { items: [{ id: term, code: '26/FA', starts_on: '2026-08-24',
            ends_on: '2026-12-18' }], next_after: null };
        if (path.endsWith('/waitlist-offer-windows/')) data = { term: { id: term, code: '26/FA' }, definition: null,
            version: 0, published: false, timezone: 'America/Los_Angeles' };
        await route.fulfill({ json: data, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="courses"]').click();
    await page.getByRole('link', { name: 'Terms', exact: true }).click();
    await page.getByRole('button', { name: '26/FA', exact: true }).click();
    await page.getByRole('button', { name: 'Waitlist seat offers', exact: true }).click();
    for (const [rank, start] of [[2, '2026-08-31T09:00'], [3, '2026-08-24T08:00']]) {
        await page.getByRole('button', { name: 'Add step', exact: true }).click();
        await page.locator(`#waitlist-offer-step-${rank}-start`).fill(start);
    }
    await page.getByLabel('Reason for publication').fill('Fictional unordered steps.');
    await page.getByRole('button', { name: 'Review seat offer windows', exact: true }).click();
    await expect(page.getByText('Give each later step a start time later than the step before it.', { exact: true }))
        .toBeVisible();
    expect(sent.filter(path => path.endsWith('/review/'))).toHaveLength(0);
});

test('a section can follow term offer windows and staff see the effective window and its source', async ({ page }) => {
    let published = false;
    const { calls, errors } = await staffFixture(page, {
        result: (result, path) => {
            if (!path.endsWith('/waitlist/policy/') || !result.policy || result.policy.allocation !== 'timed_offer') return result;
            const view = { timezone: 'America/Los_Angeles', registration_closes_at: '2026-09-01T06:59:59Z' };
            return { ...result, offer_window: result.policy.offer_window === 'term'
                ? published ? { source: 'term', published: true, publication_id: id(93), version: 2, step: 2, offer_hours: 24,
                    steps: [{ offer_hours: 48 }, { offer_hours: 24, starts_at: '2026-08-24T15:00:00Z' }], ...view }
                    : { source: 'term', published: false, ...view }
                : { source: 'section', offer_hours: result.policy.offer_hours, ...view } };
        },
    });
    await page.getByRole('button', { name: 'Waitlist policy', exact: true }).click();
    await page.getByLabel('Allow waitlisting for this section', { exact: true }).check();
    await expect(page.getByLabel('Use term offer windows', { exact: true })).toBeHidden();
    await page.getByLabel('Offer open seats with a deadline', { exact: true }).check();
    await expect(page.getByLabel('Set hours for this section', { exact: true })).toBeChecked();
    await page.getByLabel('Use term offer windows', { exact: true }).check();
    await expect(page.getByLabel('Seat offer window (hours)')).toBeHidden();
    await page.getByLabel('Reason for this section policy').fill('Fictional term window approval.');
    await page.getByRole('button', { name: 'Review waitlist policy', exact: true }).click();
    await expect(page.getByText(/term seat offer windows/).first()).toBeVisible();
    await page.getByRole('button', { name: 'Confirm waitlist policy', exact: true }).click();
    await expect(page.getByText('Section waitlist policy recorded.', { exact: true })).toBeVisible();
    expect(calls.at(-1).data.policy).toEqual({ ...defaults(), enabled: true, allocation: 'timed_offer', offer_window: 'term' });
    await page.getByRole('button', { name: 'Back to section', exact: true }).click();
    await page.getByRole('button', { name: 'Waitlist policy', exact: true }).click();
    await expect(page.getByLabel('Use term offer windows', { exact: true })).toBeChecked();
    await expect(page.getByText(/This term has no published seat offer windows, so no offers are issued/)).toBeVisible();
    await expect(page.getByText(/Deadlines never pass the close of registration/)).toBeVisible();
    published = true;
    await page.getByRole('button', { name: 'Reload section policy', exact: true }).click();
    await expect(page.getByText('Offers issued now last 24 hours: term publication revision 2, step 2.', { exact: true }))
        .toBeVisible();
    expect(calls.every(c => c.csrf === 'fictional-test-token')).toBe(true);
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    expect(errors).toEqual([]);
});
