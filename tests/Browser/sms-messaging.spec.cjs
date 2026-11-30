'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const fixture = require('./helpers/notification-person.cjs');

async function accessible(page) {
    const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(item => ({ id: item.id, targets: item.nodes.map(node => node.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}

test('portal owner explicitly requests a code and separately verifies and opts in without browser persistence', async ({ page }) => {
    const f = await fixture(page, { portal: true, smsEnabled: true });
    await f.open();
    await page.getByLabel('Your mobile number', { exact: true }).fill('+15005550006');
    const requested = page.getByLabel('I control this number and request one verification text. Message and data rates may apply.', { exact: true });
    await requested.check();
    await page.getByRole('button', { name: 'Send verification code', exact: true }).click();
    await expect(page.getByText('•••• 0006', { exact: true })).toBeVisible();
    expect(f.sms().enabled).toBe(false);
    await page.getByLabel('Verification code', { exact: true }).fill('123456');
    await page.getByLabel(/^I agree to receive operational text messages from my institution\./).check();
    await page.getByRole('button', { name: 'Verify and opt in', exact: true }).click();
    await expect(page.getByText('Verified mobile consent is active.', { exact: true })).toBeVisible();
    expect(f.smsPosts.map(post => post.data.action)).toEqual(['start', 'confirm']);
    expect(f.smsPosts.every(post => post.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html {font-size:200% !important}' });
    await accessible(page);
    await page.getByRole('button', { name: 'Stop text messages', exact: true }).click();
    await expect(page.getByText('Text messages are off or mobile verification needs renewal.', { exact: true })).toBeVisible();
    expect(f.smsPosts[2].data.action).toBe('stop');
    expect(f.errors).toEqual([]);
});

test('person drawer staff can stop texts but have no number verification or consent controls', async ({ page }) => {
    const f = await fixture(page, { other: true, smsEnabled: true,
        sms: { version: 4, state: 'verified', enabled: true, phone_mask: '•••• 0006' } });
    await f.open();
    await expect(page.getByText('Only this person can verify a number and opt in. Staff may stop delivery.', { exact: true })).toBeVisible();
    await expect(page.getByLabel('Your mobile number', { exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Verification code', { exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Stop text messages', exact: true }).click();
    await expect(page.getByText('Text messages are off or mobile verification needs renewal.', { exact: true })).toBeVisible();
    expect(f.smsPosts.map(post => post.data)).toEqual([{ action: 'stop', version: 4 }]);
    expect(f.errors).toEqual([]);
});

async function settings(page) {
    const f = await fixture(page);
    const calls = [];
    let state = { version: 1, enabled: true, account_sid: 'AC' + 'a'.repeat(32), verify_service_sid: 'VA' + 'b'.repeat(32),
        messaging_service_sid: 'MG' + 'c'.repeat(32), sender_label: 'Eastbound', allowed_prefixes: ['+1'], consent_days: 90,
        token_configured: true, inbound_url: 'https://campus.example.invalid/integrations/twilio/sms/inbound/' };
    await page.route('**/sis/communications/sms/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const raw = req.postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        calls.push({ path, data });
        if (path.endsWith('/review/')) {
            const { version, ...visible } = state;
            return route.fulfill({ json: { review_token: 'fictional-private-review', settings: { ...visible, sender_label: data.sender_label } } });
        }
        if (path.endsWith('/confirm/')) state = { ...state, version: 2, sender_label: 'Fictional University' };
        if (path.endsWith('/composer/')) return route.fulfill({ json: { sender_label: 'Eastbound', suffix: 'Reply STOP to opt out.', maximum_units: 160 } });
        await route.fulfill({ json: state });
    });
    await page.locator('.workspace-nav-link[data-workspace="campaigns"]').click();
    return { f, calls };
}

test('staff settings use an explicit review with no saved token disclosure and reflow on small screens', async ({ page }) => {
    const { f, calls } = await settings(page);
    await page.getByRole('button', { name: 'Text messaging settings', exact: true }).click();
    const token = page.getByLabel('Authentication token', { exact: true });
    await expect(token).toBeVisible();
    await page.screenshot({ path: '/tmp/etsis-sms-settings-desktop.png' });
    await expect(token).toHaveValue('');
    await page.getByLabel('Institution name in texts', { exact: true }).fill('Fictional University');
    await token.fill('d'.repeat(32));
    await page.getByLabel(/^I configured and tested the Verify service/).check();
    await page.getByRole('button', { name: 'Review text settings', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm text settings', exact: true })).toBeVisible();
    await expect(token).toHaveValue('');
    await expect(page.locator('#drawer-body')).not.toContainText('d'.repeat(32));
    expect(calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(0);
    await page.setViewportSize({ width: 320, height: 900 });
    await accessible(page);
    await page.addStyleTag({ content: 'html {font-size:200% !important}' });
    await accessible(page);
    await page.getByRole('button', { name: 'Confirm text settings', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review text settings', exact: true })).toBeVisible();
    await expect(page.getByLabel('Institution name in texts', { exact: true })).toBeVisible();
    await expect(page.getByLabel('Institution name in texts', { exact: true })).toHaveValue('Fictional University');
    expect(calls.find(call => call.path.endsWith('/confirm/')).data).toEqual({ review_token: 'fictional-private-review' });
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
    await page.screenshot({ path: '/tmp/etsis-sms-settings-phone.png' });
});

test('SMS composer previews the complete text and prevents oversized Unicode before saving', async ({ page }) => {
    const { f } = await settings(page);
    await page.getByRole('button', { name: 'Draft a message', exact: true }).click();
    await page.getByLabel('Delivery method', { exact: true }).selectOption('sms');
    await page.getByRole('textbox', { name: 'Subject', exact: true }).fill('Fictional registration update');
    await page.getByRole('textbox', { name: 'Message', exact: true }).fill('Check your account.');
    await expect(page.locator('#drawer-body .message-preview')).toHaveText('Eastbound: Check your account. Reply STOP to opt out.');
    await page.getByRole('textbox', { name: 'Message', exact: true }).fill('😀'.repeat(100));
    expect(await page.getByRole('textbox', { name: 'Message', exact: true }).evaluate(input => input.validity.customError)).toBe(true);
    await page.getByLabel('Delivery method', { exact: true }).selectOption('email');
    expect(await page.getByRole('textbox', { name: 'Message', exact: true }).evaluate(input => input.validity.customError)).toBe(false);
    expect(f.errors).toEqual([]);
});

test('SMS audience and background confirmations retain the exact text and consent review without browser sending', async ({ page }) => {
    const f = await fixture(page);
    const id = '01K00000000000000000000010';
    const person = { id: '01K00000000000000000000020', user_id: '01K00000000000000000000021',
        given_name: 'Fictional', family_name: 'Reader', institutional_id: 'TEST-ONLY' };
    const fullText = 'Eastbound: Check your campus account. Reply STOP to opt out.';
    const calls = [];
    let queued = false, confirmed = false;
    await page.route('**/sis/**', async route => {
        const request = route.request(), path = new URL(request.url()).pathname;
        const raw = request.postData(), data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        calls.push({ path, data });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/data/campaigns/') result.items = [{ id, status: queued ? 'queued' : 'draft' }];
        else if (path === `/sis/campaigns/${id}/`) result = { id, subject: 'Fictional SMS notice', body: 'Check your campus account.',
            delivery_text: fullText, channel: 'sms', version: queued ? 1 : 0, status: queued ? 'queued' : 'draft',
            is_owner: true, can_dispatch: true, sms_receipts: {} };
        else if (path.endsWith('/recipients/search/')) result.items = [person];
        else if (path.endsWith('/recipient-review/')) result = { subject: 'Fictional SMS notice', body: 'Check your campus account.',
            channel: 'sms', delivery_text: fullText, version: 0, sms_review: 'fictional-exact-consent-review', recipients: [person] };
        else if (path.endsWith('/queue/')) queued = true;
        else if (path.endsWith('/delivery-setup/')) result = { timezone: 'UTC', suggested_local: '2027-01-01T09:00' };
        else if (path.endsWith('/delivery-review/')) result = { subject: 'Fictional SMS notice', body: 'Check your campus account.',
            channel: 'sms', delivery_text: fullText, review_token: 'fictional-background-review', send_after: null,
            recipients: [{ name: 'Fictional Reader', institutional_id: 'TEST-ONLY' }] };
        else if (path.endsWith('/delivery-confirm/')) confirmed = true;
        else if (path.endsWith('/delivery-progress/')) result = { status: confirmed ? 'active' : 'unconfirmed',
            campaign_status: 'queued', version: 0, total: 1, counts: { queued: 1, sending: 0, sent: 0, needs_review: 0, closed: 0 } };
        else return route.fallback();
        await route.fulfill({ json: result });
    });
    await page.locator('.workspace-nav-link[data-workspace="campaigns"]').click();
    await page.getByRole('button', { name: `…${id.slice(-8)}`, exact: true }).click();
    await expect(page.locator('.message-preview')).toHaveText(fullText);
    await page.getByRole('button', { name: 'Choose recipients', exact: true }).click();
    await page.getByLabel('Find people', { exact: true }).fill('Fictional');
    await page.getByRole('button', { name: 'Find recipients', exact: true }).click();
    await page.getByRole('checkbox', { name: 'Fictional Reader · TEST-ONLY', exact: true }).check();
    await page.getByRole('button', { name: 'Review message and recipients', exact: true }).click();
    await expect(page.locator('.message-preview')).toHaveText(fullText);
    expect(queued).toBe(false);
    await page.getByRole('button', { name: 'Confirm recipient queue', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review background delivery', exact: true })).toBeVisible();
    expect(calls.find(call => call.path.endsWith('/queue/')).data).toEqual({ version: 0,
        recipients: [{ user_id: person.user_id }], sms_review: 'fictional-exact-consent-review' });
    expect(confirmed).toBe(false);
    await page.getByRole('button', { name: 'Review background delivery', exact: true }).click();
    await expect(page.locator('.message-preview')).toHaveText(fullText);
    await page.getByRole('button', { name: 'Confirm background delivery', exact: true }).click();
    await expect(page.getByRole('progressbar', { name: 'Confirmed sends', exact: true })).toHaveAttribute('aria-valuenow', '0');
    expect(calls.find(call => call.path.endsWith('/delivery-confirm/')).data).toEqual({ review_token: 'fictional-background-review' });
    expect(calls.some(call => call.path.endsWith('/dispatch/'))).toBe(false);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});
