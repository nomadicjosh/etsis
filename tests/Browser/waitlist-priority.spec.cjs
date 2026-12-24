const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { staffFixture, defaults, id } = require('./support/staff-waitlist-fixture.cjs');

/* Ranked priority groups and lotteries on the staff waitlist screens: fictional programs and students only. */
const psychology = id(41), history = id(42);
const programs = [
    { id: psychology, code: 'PSY.AA', title: 'Fictional Associate of Arts in Psychology' },
    { id: history, code: 'HIST.BA', title: 'Fictional history program' },
];

async function accessible(page) {
    const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}

async function programSearch(page) {
    const searches = [];
    await page.route('**/portal/api/programs/**', async route => {
        const query = new URL(route.request().url()).searchParams.get('q') || '';
        searches.push(query);
        const items = programs.filter(item => `${item.code} ${item.title}`.toLowerCase().includes(query.toLowerCase()));
        await route.fulfill({ json: { items, next_after: null }, headers: { 'Cache-Control': 'private, no-store' } });
    });
    return searches;
}

test('staff rank priority groups with programs, credits and degree need, then a lottery, through review', async ({ page }) => {
    const searches = await programSearch(page);
    const { calls, errors } = await staffFixture(page);
    await page.getByRole('button', { name: 'Waitlist policy', exact: true }).click();
    await page.getByLabel('Allow waitlisting for this section', { exact: true }).check();
    await expect(page.getByRole('button', { name: 'Add priority group', exact: true })).toBeHidden();
    await page.getByLabel('Priority groups, then first-come or a lottery within each group', { exact: true }).check();
    await page.getByRole('button', { name: 'Add priority group', exact: true }).click();
    await expect(page.locator('#section-waitlist-group-1-label')).toBeFocused();
    await page.locator('#section-waitlist-group-1-label').fill('Psychology majors');
    await page.locator('#section-waitlist-group-1-program-search').fill('psy');
    await page.locator('#section-waitlist-group-1-program-search').press('Enter');
    await page.getByRole('button', { name: 'Add PSY.AA — Fictional Associate of Arts in Psychology', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Remove PSY.AA — Fictional Associate of Arts in Psychology', exact: true }))
        .toBeVisible();
    await page.getByRole('button', { name: 'Add priority group', exact: true }).click();
    await page.locator('#section-waitlist-group-2-label').fill('Sixty credits and needed');
    await page.locator('#section-waitlist-group-2-credits').fill('60');
    await page.locator('#section-waitlist-group-2-needed').check();
    await page.getByRole('button', { name: 'Move priority group 2 up', exact: true }).click();
    await expect(page.locator('#section-waitlist-group-1-label')).toHaveValue('Sixty credits and needed');
    await expect(page.locator('#section-waitlist-group-1-label')).toBeFocused();
    await expect(page.getByRole('status').first()).toBeAttached();
    await page.getByRole('button', { name: 'Add priority group', exact: true }).click();
    await page.getByRole('button', { name: 'Remove priority group 3', exact: true }).click();
    await expect(page.locator('#section-waitlist-group-3-label')).toHaveCount(0);
    await page.getByLabel('Lottery at a set time', { exact: true }).check();
    await page.getByLabel('Lottery draw time (your local time)').fill('2027-01-15T09:30');
    const drawAt = await page.evaluate(() => new Date('2027-01-15T09:30').toISOString().replace(/\.\d{3}Z$/, 'Z'));
    await page.getByLabel('Reason for this section policy').fill('Fictional priority approval.');
    await page.getByRole('button', { name: 'Review waitlist policy', exact: true }).click();
    await expect(page.getByText(/Priority order: Sixty credits and needed, Psychology majors, then everyone else\./).first())
        .toBeVisible();
    await expect(page.getByText(/Lottery within each group at/).first()).toBeVisible();
    await page.getByRole('button', { name: 'Confirm waitlist policy', exact: true }).click();
    await expect(page.getByText('Section waitlist policy recorded.', { exact: true })).toBeVisible();
    expect(calls.at(-1).data.policy).toEqual({ ...defaults(), enabled: true, ordering: 'ranked',
        priority_groups: [
            { label: 'Sixty credits and needed', minimum_earned_credits_milli: 60000, needed_for_degree: true },
            { label: 'Psychology majors', program_ids: [psychology] },
        ], within: 'lottery', lottery_draw_at: drawAt });
    expect(searches).toEqual(['psy']);
    expect(calls.every(c => c.csrf === 'fictional-test-token')).toBe(true);
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    expect(errors).toEqual([]);
});

test('a group without any student fact is not reviewed and the draft survives a reload', async ({ page }) => {
    await programSearch(page);
    const { calls, errors } = await staffFixture(page);
    await page.getByRole('button', { name: 'Waitlist policy', exact: true }).click();
    await page.getByLabel('Priority groups, then first-come or a lottery within each group', { exact: true }).check();
    await page.getByRole('button', { name: 'Add priority group', exact: true }).click();
    await page.locator('#section-waitlist-group-1-label').fill('Unfinished group');
    await page.getByLabel('Reason for this section policy').fill('Fictional priority approval.');
    await page.getByRole('button', { name: 'Review waitlist policy', exact: true }).click();
    await expect(page.getByText('Give each priority group a name and at least one student fact.', { exact: true })).toBeVisible();
    expect(calls.filter(c => c.path.endsWith('/policy/review/'))).toHaveLength(0);
    await page.getByRole('button', { name: 'Reload section policy', exact: true }).click();
    await expect(page.locator('#section-waitlist-group-1-label')).toHaveValue('Unfinished group');
    await expect(page.getByLabel('Priority groups, then first-come or a lottery within each group', { exact: true })).toBeChecked();
    expect(errors).toEqual([]);
});

test('a ranked queue shows each group, pages by place and offers only a lottery draw before the draw', async ({ page }) => {
    const ranked = { ...defaults(), enabled: true, ordering: 'ranked', within: 'lottery', lottery_draw_at: '2026-01-15T17:30:00Z',
        priority_groups: [{ label: 'Psychology majors', program_ids: [psychology] }] };
    let drawn = false;
    const { calls, errors } = await staffFixture(page, {
        result: (result, path) => {
            if (path.endsWith('/waitlist/policy/')) return { policy: ranked, version: 3, waiting_count: 2,
                program_labels: { [psychology]: { code: 'PSY.AA', title: 'Fictional psychology' } },
                lottery: { draw_at: ranked.lottery_draw_at, drawn, timezone: 'America/Los_Angeles' } };
            if (path.endsWith('/waitlist/') || path.endsWith('/waitlist/offers/')) {
                if (path.endsWith('/offers/')) drawn = true;
                return { section_id: result.section_id ?? id(1), section_code: 'HIST 101.A', after: 0, active_before_page: 0,
                    policy: ranked, waiting_count: 2, seats_remaining: 1,
                    lottery: { draw_at: ranked.lottery_draw_at, drawn, timezone: 'America/Los_Angeles' },
                    items: [
                        { entry_id: id(600), student_id: id(2), current_name: 'Fictional Major', current_institutional_id: 'S-1',
                            accepted_position: 9, rank: 1, priority_group: { rank: 1, of: 2, label: 'Psychology majors' } },
                        { entry_id: id(601), student_id: id(9), current_name: 'Fictional Other', current_institutional_id: 'S-2',
                            accepted_position: 2, rank: 2, priority_group: { rank: 2, of: 2, label: null } },
                    ], next_after: null };
            }
            return result;
        },
    });
    await page.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    const region = page.getByRole('region', { name: 'Accepted waitlist order', exact: true });
    await expect(region).toContainText('Psychology majors');
    await expect(region).toContainText('Everyone else');
    await expect(page.getByText(/The lottery draw time has passed/)).toBeVisible();
    await expect(page.getByRole('button', { name: 'Review registration for oldest request', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Draw lottery now', exact: true }).click();
    await expect(page.getByText('The lottery draw was recorded. The queue shows the drawn order.', { exact: true })).toBeVisible();
    await expect(page.getByText('The lottery was drawn. Places follow the recorded draw.', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Review registration for oldest request', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Draw lottery now', exact: true })).toHaveCount(0);
    expect(calls.filter(c => c.path.endsWith('/waitlist/offers/'))).toHaveLength(1);
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    expect(errors).toEqual([]);
});
