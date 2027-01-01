const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id, student } = require('./support/owner-transcript-fixture.cjs');

// Fictional people and terms only; every portal read is mocked.
const section = page => page.getByRole('region', { name: 'Enrollment verification letter' });
const fall = { id: id(40), code: '2026FA', starts_on: '2026-08-24', ends_on: '2026-12-12' };
const spring = { id: id(41), code: '2026SP', starts_on: '2026-01-12', ends_on: '2026-05-08' };
const letter = (overrides = {}) => ({ student_id: student, institution: 'Fictional Harbor College', name: 'Fictional Student',
    institutional_id: 'FICT.001', program: { code: 'PSY-AA', title: 'Fictional Psychology' }, term: fall, term_timing: 'current',
    credits_milli: 12000, enrollment_count: 4, classification: { code: 'FULL', label: 'Full time' },
    checked_at: '2026-08-10T17:00:00Z', note: 'Call the fictional registrar at 555-0100.', ...overrides });
test.use({ timezoneId: 'UTC' });

async function open(page, options = {}) {
    const s = await fixture(page, { verification: { enabled: true, note: null }, alters: {}, ...options });
    s.letters = [];
    await page.route(/\/portal\/api\/students\/[^/]+\/enrollment-verification\//, async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json'));
        s.letters.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        if (path.endsWith('/terms/')) return route.fulfill({ json: { items: [fall, spring], next_after: null } });
        if (s.refuse) return route.fulfill({ status: 422, json: { errors: [{ field: 'enrollment_verification', message: s.refuse }] } });
        return route.fulfill({ json: letter(s.letter ?? {}), headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.reload();
    await expect(section(page).getByLabel('Term', { exact: true })).toBeEnabled();
    return s;
}
async function accessible(page) {
    const scan = await new AxeBuilder({ page }).include('#campus-service-content')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => ({ id: item.id, nodes: item.nodes.map(node => node.target) }))).toEqual([]);
}

test('a student creates a printable letter for a chosen term with CSRF and sees only verification facts', async ({ page }) => {
    const s = await open(page);
    await expect(section(page).getByRole('combobox', { name: 'Term' }).locator('option')).toHaveText([
        '2026FA (Aug 24, 2026 – Dec 12, 2026)', '2026SP (Jan 12, 2026 – May 8, 2026)']);
    await accessible(page);
    await section(page).getByRole('button', { name: 'Create letter', exact: true }).press('Enter');
    const article = section(page).getByRole('article', { name: 'Enrollment verification' });
    await expect(article).toBeFocused();
    await expect(article).toContainText('Fictional Harbor College');
    await expect(article).toContainText('This letter confirms that Fictional Student is registered in 4 course(s) for term 2026FA.');
    await expect(article).toContainText('Registered credits12');
    await expect(article).toContainText('Enrollment statusFull time');
    await expect(article).toContainText('Call the fictional registrar at 555-0100.');
    await expect(article.locator('time, p').filter({ hasText: 'Registrations checked' })).toContainText('Aug 10, 2026');
    await expect(section(page).getByRole('status')).toContainText('Your letter is ready.');
    await expect(article.getByRole('button', { name: 'Print letter', exact: true })).toBeVisible();
    const writes = s.letters.filter(c => !c.path.endsWith('/terms/'));
    expect(writes).toHaveLength(1);
    expect(writes[0].path).toBe(`/portal/api/students/${student}/enrollment-verification/`);
    expect(writes[0].data).toEqual({ term_id: fall.id });
    expect(writes[0].csrf).toBeTruthy();
    await accessible(page);
    expect(s.errors).toEqual([]);
});

test('a refused term is explained in the status and no letter is shown', async ({ page }) => {
    const s = await open(page);
    s.refuse = 'You have no active registrations in this term, so no enrollment verification can be printed for it.';
    await section(page).getByRole('combobox', { name: 'Term' }).selectOption(spring.id);
    await section(page).getByRole('button', { name: 'Create letter', exact: true }).click();
    await expect(section(page).getByRole('status')).toHaveText(s.refuse);
    await expect(section(page).getByRole('article')).toHaveCount(0);
    await accessible(page);
});

test('a reply for another student or term is never shown as a letter', async ({ page }) => {
    const s = await open(page);
    s.letter = { term: spring };
    await section(page).getByRole('button', { name: 'Create letter', exact: true }).click();
    await expect(section(page).getByRole('status')).toHaveText('We couldn’t prepare that right now. Try again in a moment.');
    await expect(section(page).getByRole('article')).toHaveCount(0);
});

test('letters turned off point the student to the registrar', async ({ page }) => {
    await fixture(page, { verification: { enabled: false, note: null } });
    await expect(section(page)).toContainText('Enrollment verification letters are not offered online. Contact the registrar');
    await expect(section(page).getByRole('button', { name: 'Create letter' })).toHaveCount(0);
    await accessible(page);
});

test('the letter reflows on a narrow screen and prints without the rest of the page', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await open(page);
    await section(page).getByRole('button', { name: 'Create letter', exact: true }).click();
    await expect(section(page).getByRole('article')).toBeFocused();
    const layout = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
    expect(layout.scroll).toBeLessThanOrEqual(layout.width);
    await page.emulateMedia({ media: 'print' });
    await expect(page.getByRole('button', { name: 'Request official transcript', exact: true })).toBeHidden();
    await expect(section(page).getByRole('article')).toContainText('Fictional Student');
});
