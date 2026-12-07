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
