const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const path = require('node:path');

// The registration review names the institution's time zone beside the window, ends a midnight close on the previous
// day there, and adds the student's own time when their device is set to another zone.
const id = n => String(n).padStart(26, '0');
const review = window => ({
    operation_id: id(3), revision: 'a'.repeat(64), review_token: 'private-proof',
    section: {
        id: id(4), active: true, seats_remaining: 20, code: 'A', course_code: 'TEST.101', course_title: 'Fictional course',
        credits_milli: 3000, term_starts_on: '2026-08-01', term_ends_on: '2026-12-31',
        registration_window: { opens_at: '2026-08-01T16:00:00+00:00', course_limit: 6, published: true,
            timezone: 'America/Los_Angeles', revision: 'b'.repeat(64), ...window },
    },
    students: [{
        id: id(2), given_name: 'Fictional', family_name: 'Student', institutional_id: 'TEST-42', active: true,
        enrollment_id: null, issues: [], prerequisites: { status: 'not_required' },
        schedule: { status: 'clear', blocked: false, conflict_count: 0, unpublished_count: 0, conflicts: [] },
        charges: { currency: 'USD', total_minor: 1000, problems: [],
            items: [{ name: 'Section fee', basis: 'section', minor: 1000, currency: 'USD', status: 'new' }] },
    }],
});
const render = async (page, data) => {
    await page.setContent('<!doctype html><html lang="en"><head><title>Fictional registration review</title></head><body>'
        + '<main class="container p-3"><h1>Review registration</h1><script id="campus-config" type="application/json">'
        + '{"registration_window_labels":{"window":"Registration window:"}}</script><div id="review"></div></main></body></html>');
    await page.addStyleTag({ path: path.resolve('public/assets/vendor/bootstrap.min.css') });
    await page.addScriptTag({ path: path.resolve('public/assets/js/campus-time.js') });
    await page.addScriptTag({ path: path.resolve('public/assets/js/review-guidance.js') });
    await page.addScriptTag({ path: path.resolve('public/assets/js/registration-schedule.js') });
    await page.evaluate(data => {
        const node = (tag, attributes = {}, ...children) => {
            const el = document.createElement(tag);
            for (const [key, value] of Object.entries(attributes ?? {})) {
                if (typeof value === 'string') el.setAttribute(key, value);
            }
            el.append(...children.flat().filter(child => child !== null && child !== undefined && child !== false));
            return el;
        };
        document.getElementById('review').append(window.createRegistrationSchedule({ node })
            .registration(data, (minor, currency) => `${minor / 100} ${currency}`));
    }, data);
    return page.locator('#review p', { hasText: 'Registration window:' });
};
const accessible = async page => {
    await page.setViewportSize({ width: 320, height: 800 });
    await page.addStyleTag({ content: 'html {font-size:200% !important;}' });
    // The bare harness has no application stylesheet, so only the window's own line is measured for reflow.
    const line = page.locator('#review p', { hasText: 'Registration window:' });
    expect(await line.evaluate(el => el.scrollWidth <= el.clientWidth && el.getBoundingClientRect().right <= innerWidth))
        .toBe(true);
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => item.id)).toEqual([]);
};

test.describe('on a device in the institution time zone', () => {
    test.use({ timezoneId: 'America/Los_Angeles' });
    test('the window names the zone, ends a midnight close on the previous day and adds no second time', async ({ page }) => {
        const line = await render(page, review({ closes_at: '2026-08-31T07:00:00+00:00' }));
        await expect(line).toContainText(/Registration window: Aug 1, 2026, 9:00\sAM\sPacific Daylight Time through the end of Aug 30, 2026 \(midnight Pacific Daylight Time\)\./);
        await expect(line.locator('time[datetime="2026-08-31T07:00:00+00:00"]')).toHaveText('Aug 30, 2026 (midnight Pacific Daylight Time)');
        await expect(line).toContainText('Maximum 6 courses. Published policy verified.');
        await expect(line).not.toContainText('your time');
        await accessible(page);
    });
});

test.describe('on a device in another time zone', () => {
    test.use({ timezoneId: 'Asia/Tokyo' });
    test('the window adds the student\'s own time beside each institution time', async ({ page }) => {
        const line = await render(page, review({ closes_at: '2026-08-31T07:00:00+00:00' }));
        await expect(line).toContainText(/9:00\sAM\sPacific Daylight Time \(Aug 2, 2026, 1:00\sAM\sJapan Standard Time your time\)/);
        await expect(line).toContainText(/through the end of Aug 30, 2026 \(midnight Pacific Daylight Time\) \(Aug 31, 2026, 4:00\sPM\sJapan Standard Time your time\)\./);
        await accessible(page);
    });
    test('a close that is not midnight is shown as the institution time', async ({ page }) => {
        const line = await render(page, review({ closes_at: '2026-09-01T00:30:00+00:00' }));
        await expect(line).toContainText(/through Aug 31, 2026, 5:30\sPM\sPacific Daylight Time \(Sep 1, 2026, 9:30\sAM\sJapan Standard Time your time\)\./);
    });
});
