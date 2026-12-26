const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const path = require('node:path');
const recovery = require('./admission-recovery-setup.cjs');

for (const staff of [false, true]) {
    test(`${staff ? 'staff issue' : 'applicant response'} uses one accessible private offer editor`, async ({ page }) => {
        await page.setContent('<!doctype html><html lang="en"><head><title>Fictional admission offer</title></head><body><main class="container py-4"><h1>Fictional application</h1><div id="offer"></div></main></body></html>');
        await page.addStyleTag({ path: path.resolve('public/assets/vendor/bootstrap.min.css') });
        await recovery(page);
        await require('./support/admission-labels.cjs')(page, 'admission-offer-labels');
        await page.addScriptTag({ path: path.resolve('public/assets/js/admission-offers.js') });
        await page.evaluate(staff => {
            const node = (tag, attributes = {}, ...children) => {
                const element = document.createElement(tag);
                for (const [name, value] of Object.entries(attributes)) {
                    if (typeof value === 'boolean') element[name] = value;
                    else element.setAttribute(name, value);
                }
                element.append(...children); return element;
            };
            let reviewed, offer = { id: '1'.repeat(26), title: 'Fictional admission offer', message: 'Welcome to the fictional program.', status: 'pending', require_acceptance: true, respond_by: null };
            window.offerWrites = [];
            window.createAdmissionOffers({ node, notify() {}, task: run => Promise.resolve().then(run),
                request: async (url, method, body) => {
                    if (method === 'POST') window.offerWrites.push({ url, body });
                    if (url.endsWith('/review/')) return reviewed = { application_id: 'fictional-application',
                        channel: staff ? 'staff' : 'owner', operation_id: '2'.repeat(26), action: body.action,
                        offer: { ...offer, id: staff ? '2'.repeat(26) : offer.id, title: body.title || offer.title, message: body.message || offer.message, status: body.action === 'issue' ? 'pending' : 'accepted' }, review_token: 'fictional-private-review' };
                    if (url.endsWith('/commit/')) { offer = { ...offer, status: staff ? 'pending' : 'accepted' }; return reviewed; }
                    return { application_id: 'fictional-application', channel: staff ? 'staff' : 'owner', offer: staff ? null : offer, application_status: 'accepted', entry_review_required: false, withdrawal_pending: false, response_open: !staff && offer.status === 'pending', policy: { require_acceptance: true, revision: 0 } };
                } }).mount(document.getElementById('offer'), 'fictional-application', { staff, canIssue: staff, canPolicy: staff });
        }, staff);
        await page.getByRole('button', { name: 'Admission offer', exact: true }).press('Enter');
        await page.getByRole('button', { name: staff ? 'Issue offer' : 'Accept offer', exact: true }).click();
        if (staff) {
            await page.getByLabel('Offer letter', { exact: true }).fill('Welcome to the fictional program.');
            await page.getByLabel('Reason', { exact: true }).fill('Fictional reviewed offer.');
        }
        await page.getByRole('button', { name: 'Review', exact: true }).click();
        await expect(page.getByRole('button', { name: 'Confirm', exact: true })).toBeFocused();
        expect(await page.evaluate(() => window.offerWrites.filter(item => item.url.endsWith('/commit/')))).toEqual([]);
        await page.setViewportSize({ width: 390, height: 844 });
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
        expect(scan.violations.map(item => item.id)).toEqual([]);
        await page.getByRole('button', { name: 'Confirm', exact: true }).press('Enter');
        await expect.poll(() => page.evaluate(() => window.offerWrites.filter(item => item.url.endsWith('/commit/')).length)).toBe(1);
        const writes = await page.evaluate(() => window.offerWrites);
        expect(writes.at(-1).body).toEqual({ review_token: 'fictional-private-review' });
    });
}

for (const [device, local] of [['America/Los_Angeles', null], ['Asia/Tokyo', /\(Aug 13, 2026, 3:59\sPM Japan Standard Time your time\)/]]) {
    test.describe(`an offer deadline on a device in ${device}`, () => {
        test.use({ timezoneId: device });
        test('reads as the end of the chosen day in the institution zone, named', async ({ page }) => {
            const config = JSON.stringify({ timezone: 'UTC', labels: { midnight_of: '{date} (midnight {zone})',
                your_time: '({time} your time)', end_of_day_at: '{date} ({time})' } });
            await page.setContent('<!doctype html><html lang="en"><head><title>Fictional admission offer</title></head><body>'
                + `<script id="campus-time-config" type="application/json">${config}</script>`
                + '<main class="container py-4"><h1>Fictional application</h1><div id="offer"></div></main></body></html>');
            await page.addStyleTag({ path: path.resolve('public/assets/vendor/bootstrap.min.css') });
            await recovery(page);
            await require('./support/admission-labels.cjs')(page, 'admission-offer-labels');
            await page.addScriptTag({ path: path.resolve('public/assets/js/campus-time.js') });
            await page.addScriptTag({ path: path.resolve('public/assets/js/admission-offers.js') });
            await page.evaluate(() => {
                const node = (tag, attributes = {}, ...children) => {
                    const element = document.createElement(tag);
                    for (const [name, value] of Object.entries(attributes)) {
                        if (typeof value === 'boolean') element[name] = value;
                        else element.setAttribute(name, value);
                    }
                    element.append(...children); return element;
                };
                // The payload's zone, the one the date was chosen in, takes precedence over the page's.
                const offer = { id: '1'.repeat(26), title: 'Fictional admission offer', message: 'Welcome to the fictional program.',
                    status: 'pending', require_acceptance: true, respond_by: '2026-08-12T23:59:59-07:00' };
                window.createAdmissionOffers({ node, notify() {}, task: run => Promise.resolve().then(run),
                    request: async () => ({ application_id: 'fictional-application', channel: 'owner', offer,
                        application_status: 'accepted', entry_review_required: false, withdrawal_pending: false,
                        response_open: true, timezone: 'America/Los_Angeles', policy: { require_acceptance: true } }),
                }).mount(document.getElementById('offer'), 'fictional-application', { staff: false });
            });
            await page.getByRole('button', { name: 'Admission offer', exact: true }).press('Enter');
            const offer = page.locator('#offer');
            await expect(offer).toContainText(/Respond by the end of Aug 12, 2026 \(11:59\sPM Pacific Daylight Time\)/);
            await expect(offer.locator('time')).toHaveAttribute('datetime', '2026-08-12T23:59:59-07:00');
            if (local) await expect(offer).toContainText(local);
            else await expect(offer).not.toContainText('your time');
            const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
            expect(scan.violations.map(item => item.id)).toEqual([]);
        });
    });
}
