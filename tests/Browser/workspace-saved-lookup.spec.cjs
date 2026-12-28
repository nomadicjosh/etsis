const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { workspaceTool, recordAction } = require('./support/workspace-actions.cjs');
const id = n => `01K000000000000000000000${String(n).padStart(2, '0')}`;

async function openSectionCatalogRecord(page, { lookupFails = false } = {}) {
    const errors = [], sent = [];
    const saved = id(99);
    const row = { id: id(1), code: 'MATH.101.A', course_code: 'MATH.101', course_title: 'Fictional algebra',
        term_id: id(2), term_code: '26/FA', capacity: 20, active: true, enrolled: 5,
        minimum_enrollment: 12, published_minimum: 10, below_target: true, target_changed: false };
    const newer = Array.from({ length: 50 }, (_, n) => ({ id: id(n + 10), owner_user_id: `01K0000000000000000000U${String(n).padStart(3, '0')}`,
        given_name: 'Later', family_name: `Student ${n}`, institutional_id: `2${String(n).padStart(4, '0')}` }));
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const input = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        if (input) sent.push({ path, input });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/terms/') result = { items: [{ id: id(2), code: '26/FA' }], next_after: null };
        else if (path === '/sis/ui/data/faculty/') {
            if (input?.search === saved && lookupFails) {
                return route.fulfill({ status: 503, json: { error: 'Fictional lookup outage.' } });
            }
            result = input?.search === saved
                ? { items: [{ id: id(98), owner_user_id: saved, given_name: 'Early', family_name: 'Instructor', institutional_id: '10001' }], next_after: null }
                : { items: newer, next_after: newer[49].id };
        } else if (path === `/sis/ui/catalog/sections/${id(1)}/`) {
            result = { ...row, course_id: id(3), faculty_user_id: saved, fee_minor: 0, currency: 'USD',
                delivery_mode: 'online', web_registration: true, revision: 'a'.repeat(64) };
        } else if (path.endsWith('/publication/setup/')) result = { section: row,
            term: { id: id(2), code: '26/FA', starts_on: '2026-08-01', ends_on: '2026-12-20' },
            course_definition: null, latest: null, selected_offering: null, has_student_records: false,
            publication_status: 'unpublished', faculty_label: 'Early Instructor' };
        else if (path.endsWith('/publication/page/')) result = { items: [], next_cursor: null };
        else if (path === '/sis/sections/enrollment-review/') result = { items: [row], next_after: null };
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="courses"]').click();
    await workspaceTool(page, 'Enrollment targets');
    await page.getByLabel('Academic term', { exact: true }).selectOption(id(2));
    await page.getByRole('button', { name: 'Review sections', exact: true }).click();
    await page.getByRole('button', { name: 'MATH.101.A', exact: true }).click();
    await recordAction(page, 'Edit catalog record');
    return { errors, sent, saved };
}

test('a saved instructor older than the first page of faculty keeps their name in the catalog record form', async ({ page }) => {
    const { errors, sent, saved } = await openSectionCatalogRecord(page);
    const faculty = page.getByLabel('Faculty account (optional)', { exact: true });
    await expect(faculty).toHaveValue(saved);
    await expect(faculty.locator('option:checked')).toHaveText('Early Instructor · 10001');
    await expect(faculty.locator('option', { hasText: 'Selected record' })).toHaveCount(0);
    expect(sent.some(x => x.path === '/sis/ui/data/faculty/' && x.input.search === saved)).toBe(true);
    await page.setViewportSize({ width: 375, height: 800 });
    const axe = await new AxeBuilder({ page }).include('#drawer-body').analyze();
    expect(axe.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(errors).toEqual([]);
});

test('a failed lookup of the saved instructor keeps the saved value with a generic label', async ({ page }) => {
    const { errors, saved } = await openSectionCatalogRecord(page, { lookupFails: true });
    const faculty = page.getByLabel('Faculty account (optional)', { exact: true });
    await expect(faculty).toHaveValue(saved);
    await expect(faculty.locator('option:checked')).toHaveText('Selected record');
    expect(errors).toEqual([]);
});
