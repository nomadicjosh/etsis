const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id, student } = require('./support/owner-transcript-fixture.cjs');

/* Official transcripts are printed, then picked up in a sealed envelope or mailed. Electronic delivery is not offered. */
const body = page => page.locator('#campus-service-content');
const field = (page, label) => body(page).getByLabel(label, { exact: true });
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const choice = page => field(page, 'How should we deliver it?');
const address = {
    name: 'Fictional Admissions Reader', organization: 'Office of Admissions, Example Graduate College',
    line1: '100 Fictional Way', line2: 'Suite 5', city: 'Exampleton', region: 'Example Province',
    postal_code: 'EX1 2MP', country: 'Fictionland',
};
const labels = {
    name: 'Recipient name', organization: 'Organization or office (optional)', line1: 'Street address',
    line2: 'Address line 2 (optional)', city: 'City or town', region: 'State, province or region (optional)',
    postal_code: 'Postal code (optional)', country: 'Country',
};

test('the request form offers sealed pickup or mail, and mail sends exactly the entered address', async ({ page }) => {
    const s = await fixture(page);
    await expect(choice(page).locator('option')).toHaveText(['Choose…', 'Pick up in a sealed envelope from the registrar',
        'Mail it to an address']);
    await expect(choice(page)).toHaveValue('pickup');
    await expect(body(page)).toContainText('Electronic delivery is not offered.');
    const fieldset = body(page).getByRole('group', { name: 'Mailing address', exact: true });
    await expect(fieldset).toBeHidden();
    await choice(page).selectOption('mail');
    await expect(fieldset).toBeVisible();
    for (const key of ['name', 'line1', 'city', 'country']) await expect(field(page, labels[key])).toHaveAttribute('required', '');
    for (const key of ['organization', 'line2', 'region', 'postal_code']) await expect(field(page, labels[key])).not.toHaveAttribute('required', '');
    await expect(field(page, labels.line1)).toHaveAttribute('autocomplete', 'address-line1');
    // An incomplete address stops in the browser: nothing is prepared or sent.
    await field(page, labels.name).fill(address.name);
    await button(page, 'Request official transcript').click();
    await expect(field(page, labels.line1)).toBeFocused();
    expect(s.calls.filter(call => ['prepare', 'request'].includes(call.stage))).toEqual([]);
    for (const [key, value] of Object.entries(address)) await field(page, labels[key]).fill(`  ${value} `);
    await page.setViewportSize({ width: 320, height: 900 });
    const scan = await new AxeBuilder({ page }).include('#campus-service-content')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await button(page, 'Request official transcript').click();
    await expect(button(page, 'Cancel request')).toBeVisible();
    const sent = s.calls.find(call => call.stage === 'request').data;
    expect(sent).toMatchObject({ student_id: student, delivery: 'mail' });
    expect(JSON.parse(sent.recipient)).toEqual(address);
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('Mail');
    expect(s.errors).toEqual([]);
});

test('switching back to pickup sends no address', async ({ page }) => {
    const s = await fixture(page);
    await choice(page).selectOption('mail');
    for (const key of ['name', 'line1', 'city', 'country']) await field(page, labels[key]).fill(address[key]);
    await choice(page).selectOption('pickup');
    await expect(body(page).getByRole('group', { name: 'Mailing address', exact: true })).toBeHidden();
    await button(page, 'Request official transcript').click();
    await expect(button(page, 'Cancel request')).toBeVisible();
    expect(s.calls.find(call => call.stage === 'request').data).toMatchObject({ delivery: 'pickup', recipient: '' });
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('Sealed pickup');
    expect(s.errors).toEqual([]);
});

test('a mailed request shows where it went and when, without the street', async ({ page }) => {
    await fixture(page);
    const request = id(77);
    await page.route(`**/portal/api/transcripts/${request}/owner-status/`, route => route.fulfill({
        headers: { 'Cache-Control': 'private, no-store' },
        json: {
            request_id: request, version: 2, requested_at: '2026-08-10T17:00:00+00:00', delivery: 'mail',
            status: 'fulfilled', prepared_at: '2026-08-11T17:00:00+00:00', delivered_at: '2026-08-12T17:00:00+00:00',
            mailed_to: { name: address.name, organization: address.organization, city: address.city, country: address.country },
        },
    }));
    await page.goto(`/portal/student/transcripts/requests/${request}/`);
    const current = page.getByRole('region', { name: 'Current status', exact: true });
    await expect(current).toContainText('Mail');
    await expect(current).toContainText('Mailing to');
    await expect(current).toContainText(`${address.name} · ${address.organization} · Exampleton, Fictionland`);
    await expect(current).toContainText('Recorded mailing time (your local time)');
    await expect(current.locator('time').last()).toHaveAttribute('datetime', '2026-08-12T17:00:00+00:00');
    await expect(page.locator('body')).not.toContainText(address.line1);
});

test('a status reply that adds an address to a pickup request is refused', async ({ page }) => {
    await fixture(page);
    const request = id(78);
    await page.route(`**/portal/api/transcripts/${request}/owner-status/`, route => route.fulfill({
        headers: { 'Cache-Control': 'private, no-store' },
        json: {
            request_id: request, version: 0, requested_at: '2026-08-10T17:00:00+00:00', delivery: 'pickup',
            status: 'pending', mailed_to: { name: address.name, organization: '', city: address.city, country: address.country },
        },
    }));
    await page.goto(`/portal/student/transcripts/requests/${request}/`);
    const current = page.getByRole('region', { name: 'Current status', exact: true });
    await expect(current).toContainText('This transcript request is unavailable to you.');
    await expect(current).not.toContainText(address.name);
});
