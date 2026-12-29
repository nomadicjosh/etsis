const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

const id = n => String(n).padStart(26, '0');
const section = { id: id(1), code: 'BIO.101.A', course_id: id(2), term_id: id(3), course_code: 'BIO.101',
    term_code: '26/FA', capacity: 30, active: 1, web_registration: 1, fee_minor: 0, currency: 'USD',
    faculty_user_id: id(10) };
const lead = { user_id: id(10), name: 'Fictional Lead' };
const partner = { user_id: id(11), name: 'Fictional Partner' };

async function setup(page, options = {}) {
    const s = { calls: [], errors: [], sequence: 1, primary: options.primary === undefined ? lead : options.primary,
        additional: options.additional ?? [] };
    const view = () => ({ section_id: section.id, section_code: section.code, primary: s.primary,
        additional: s.additional, limit: 20, revision: s.sequence.toString(16).padStart(64, '0') });
    page.on('pageerror', e => s.errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const raw = req.postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json') || '{}') : {};
        s.calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        const json = (body, status = 200) => route.fulfill({ status, json: body,
            headers: { 'Cache-Control': 'private, no-store' } });
        if (path === '/sis/ui/metrics/') return json({ cards: [], intake: [], pipeline: [], queue: [] });
        if (path === '/sis/ui/data/sections/') return json({ items: [section], next_after: null });
        if (path === '/sis/ui/data/faculty/') {
            return json({ items: [{ id: id(20), owner_user_id: lead.user_id, given_name: 'Fictional', family_name: 'Lead',
                institutional_id: 'F-LEAD' }, { id: id(21), owner_user_id: partner.user_id, given_name: 'Fictional',
                family_name: 'Partner', institutional_id: 'F-PARTNER' }], next_after: null });
        }
        const base = `/sis/sections/${section.id}/instructors/`;
        if (path === base + 'current/') return json(view());
        if ([base + 'add/', base + 'remove/', base + 'primary/'].includes(path)) {
            if (options.stale || data.revision !== view().revision) return json({ error: 'Fictional stale list.' }, 409);
            if (path.endsWith('add/')) s.additional = [...s.additional, partner];
            if (path.endsWith('remove/')) s.additional = s.additional.filter(p => p.user_id !== data.user_id);
            if (path.endsWith('primary/')) {
                const chosen = s.additional.find(p => p.user_id === data.user_id);
                s.additional = [...s.additional.filter(p => p !== chosen), s.primary];
                s.primary = chosen;
            }
            s.sequence++;
            return json(view());
        }
        return json({ items: [], next_after: null });
    });
    await page.goto('/admin/workspace/sections/');
    await page.getByRole('button', { name: section.code, exact: true }).click();
    await page.getByRole('button', { name: 'Instructors', exact: true }).click();
    return s;
}

async function accessible(page) {
    const result = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
    const layout = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
    expect(layout.scroll).toBeLessThanOrEqual(layout.width);
}

const region = page => page.getByRole('region', { name: 'Instructors' });

test('staff add a faculty member, make them primary and remove the former primary', async ({ page }) => {
    const s = await setup(page);
    const r = region(page);
    await expect(r.getByRole('heading', { name: 'Instructors for BIO.101.A' })).toBeFocused();
    await expect(r.getByText('Fictional Lead')).toBeVisible();
    await expect(r.getByText('No additional instructors.')).toBeVisible();
    await expect(r.getByText(/Instructors never appear on transcripts/)).toBeVisible();
    await accessible(page);
    await r.getByLabel('Search faculty by name or ID').fill('Fictional');
    await r.getByRole('button', { name: 'Find faculty' }).click();
    const results = r.getByRole('list', { name: 'Faculty search results' });
    await expect(results).toContainText('Fictional Partner · F-PARTNER');
    await expect(results).not.toContainText('F-LEAD');
    await accessible(page);
    await results.getByRole('button', { name: 'Add Fictional Partner · F-PARTNER as an instructor' }).click();
    await expect(r.getByRole('status')).toHaveText('Fictional Partner · F-PARTNER was added as an instructor.');
    const add = s.calls.find(c => c.path.endsWith('/instructors/add/'));
    expect(add.data).toEqual({ user_id: partner.user_id, revision: '1'.padStart(64, '0') });
    expect(add.csrf).toBeTruthy();
    await r.getByRole('button', { name: 'Make Fictional Partner the primary instructor' }).click();
    await expect(r.getByRole('status')).toContainText('Fictional Partner is now the primary instructor.');
    await r.getByRole('button', { name: 'Remove Fictional Lead as an instructor' }).click();
    await expect(r.getByRole('status')).toHaveText('Fictional Lead was removed as an instructor.');
    await expect(r.getByText('No additional instructors.')).toBeVisible();
    expect(s.calls.filter(c => c.path.includes('/instructors/') && !c.path.endsWith('current/')).map(c => c.data.revision))
        .toEqual(['1', '2', '3'].map(n => n.padStart(64, '0')));
    expect(s.errors).toEqual([]);
});

test('a stale list is reread and announced instead of overwriting another change', async ({ page }) => {
    const s = await setup(page, { additional: [partner], stale: true });
    const r = region(page);
    await r.getByRole('button', { name: 'Remove Fictional Partner as an instructor' }).click();
    await expect(r.getByRole('status')).toHaveText('Someone else changed these instructors. Review the current list and try again.');
    expect(s.calls.filter(c => c.path.endsWith('/instructors/current/'))).toHaveLength(2);
    await expect(r.getByText('Fictional Partner')).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('without a primary the add form is withheld, and the list reflows at 320 pixels', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await setup(page, { primary: null });
    const r = region(page);
    await expect(r.getByText('No primary instructor yet.')).toBeVisible();
    await expect(r.getByText('Choose a primary instructor before adding others.')).toBeVisible();
    await expect(r.getByLabel('Search faculty by name or ID')).toHaveCount(0);
    await accessible(page);
});
