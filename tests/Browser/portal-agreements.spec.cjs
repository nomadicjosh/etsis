const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

const id = n => String(n).padStart(26, '0');
const first = Array.from({ length: 20 }, (_, index) => row(index + 10));
const final = row(30);
const agreementPage = '/portal/student/agreements/';
const reader = page => page.locator('#campus-service-content');
const button = (page, name) => reader(page).getByRole('button', { name, exact: typeof name === 'string' });
const empty = { student_id: null, items: [], next_after: null, after: null };

function row(n) {
    return { id: id(n), title: `Fictional agreement ${n}`, term_label: 'Fictional term', status: 'pending',
        next_action: 'decide', deadline: null, version: 1 };
}

function detail(item) {
    return {
        id: item.id, version: 1, channel: 'owner', next_action: 'decide',
        history: [{ action: 'assign', version: 1, recorded_at: '2026-08-10T16:00:00+00:00' }],
        definition: { student_id: id(1), term_id: id(3), recipient: 'Fictional Student', term_label: item.term_label,
            status: 'pending', deadline: null, signature: null, template: {
                id: id(2), version: 1, definition: { title: item.title, body: 'Fictional private terms.',
                    consent: 'Fictional disclosure.', paper_instructions: 'Fictional paper option.', active: true },
            } },
    };
}

test('agreement discovery retries the same cursor and returns from detail with selected-row focus', async ({ page }) => {
    const cursors = [];
    let fault = true;
    await page.route('**/portal/api/agreements/**', route => {
        const url = new URL(route.request().url());
        if (url.pathname.endsWith(final.id + '/')) return route.fulfill({ json: detail(final) });
        const after = url.searchParams.get('after');
        cursors.push(after);
        if (after && fault) {
            fault = false;
            return route.fulfill({ status: 503, json: { error: 'Fictional upstream private details.' } });
        }
        return route.fulfill({ json: { student_id: id(1), after,
            items: after ? [final] : first, next_after: after ? null : first.at(-1).id } });
    });
    await page.goto(agreementPage);
    await expect(button(page, /^Review agreement and respond/)).toHaveCount(20);
    await button(page, 'Next agreement page').press('Enter');
    await expect(button(page, 'Retry agreement read')).toBeVisible();
    await expect(reader(page)).not.toContainText('Fictional upstream private details.');
    await button(page, 'Retry agreement read').press('Enter');
    const selected = button(page, /^Review agreement and respond Fictional agreement 30 Fictional term$/);
    await selected.press('Enter');
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('Fictional private terms.');
    await dialog.getByRole('button', { name: 'Back', exact: true }).press('Enter');
    await expect(selected).toBeFocused();
    await button(page, 'Previous agreement page').press('Enter');
    await expect(button(page, /^Review agreement and respond/)).toHaveCount(20);
    expect(cursors).toEqual([null, first.at(-1).id, first.at(-1).id, first.at(-1).id, null]);
});

test('an agreement continuation cannot repeat an earlier record under the correct cursor', async ({ page }) => {
    await page.route('**/portal/api/agreements/**', route => {
        const after = new URL(route.request().url()).searchParams.get('after');
        return route.fulfill({ json: { student_id: id(1), after,
            items: after ? [first[0], final] : first, next_after: after ? null : first.at(-1).id } });
    });
    await page.goto(agreementPage);
    await expect(button(page, /^Review agreement and respond/)).toHaveCount(20);
    await button(page, 'Next agreement page').press('Enter');
    await expect(reader(page).getByRole('alert')).toBeVisible();
    await expect(button(page, /^Review agreement and respond/)).toHaveCount(0);
    await expect(reader(page)).not.toContainText('Fictional agreement 30');
});

test('a retired denial cannot erase newer owner context or revive old controls', async ({ page }) => {
    let release, start;
    const held = new Promise(resolve => { release = resolve; });
    const requested = new Promise(resolve => { start = resolve; });
    let reads = 0;
    await page.route('**/portal/api/agreements/', async route => {
        if (++reads === 1) {
            start();
            await held;
            return route.fulfill({ status: 403, json: {} });
        }
        return route.fulfill({ json: { ...empty, student_id: id(1), items: [final] } });
    });
    await page.goto(agreementPage);
    await requested;
    await button(page, 'Refresh agreements').click();
    await expect(button(page, /^Review agreement and respond/)).toBeVisible();
    const denied = page.waitForResponse(r => r.status() === 403 && r.url().endsWith('/portal/api/agreements/'));
    release();
    await denied;
    await expect(button(page, /^Review agreement and respond/)).toBeVisible();
});

test('a linked applicant with no student record sees a private, accessible next step', async ({ page }) => {
    await page.route('**/portal/api/agreements/', route => route.fulfill({ json: empty }));
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto(agreementPage);
    await page.locator('html').evaluate(el => el.style.setProperty('font-size', '200%', 'important'));
    await expect(reader(page)).toContainText('Enrollment agreements appear here after the institution creates your student record.');
    await expect(button(page, /^Review agreement and respond/)).toHaveCount(0);
    expect(await reader(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    const scan = await new AxeBuilder({ page }).include('#campus-service-content').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
});
