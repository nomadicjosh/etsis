const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

const FIRST = '01HZY3X5Q7R8S9T0V1W2X3Y4ZA';
const SECOND = '01HZY3X5Q7R8S9T0V1W2X3Y4ZB';
const OPERATION = '01HZY3X5Q7R8S9T0V1W2X3Y4ZC';

function notice(id, overrides = {}) {
    return {
        id, version: 3, kind: 'password_changed', staged_at: '2026-08-09T17:00:00Z', uncertain_since: '2026-08-09T17:01:00Z',
        reason: 'handoff_failed', resends: 0, resends_left: 3, owner: 'Avery Fictional', recipient: 'a…@example.invalid',
        readable: true, address: 'current', expires_at: '2026-09-08T17:00:00Z', ...overrides,
    };
}

async function setup(page, options = {}) {
    const calls = [], errors = [];
    let notices = options.notices ?? [notice(FIRST), notice(SECOND, { kind: 'email_changed_old', owner: 'Blake Example', address: 'previous', resends: 2, resends_left: 1 })];
    let confirmFailures = options.confirmFailures ?? 0;
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : null;
        calls.push({ path, method: req.method(), data, csrf: req.headers()['x-csrf-token'], after: url.searchParams.get('after') });
        if (path === '/sis/ui/security-notices/') {
            if (options.denied) return route.fulfill({ status: 403, json: { error: 'FICTIONAL PRIVATE DETAIL' } });
            if (options.paged && !url.searchParams.get('after')) return route.fulfill({ json: { notices: [notices[0]], next: '1786294800.' + FIRST, max_resends: 3, retention_days: 30 } });
            if (options.paged) return route.fulfill({ json: { notices: notices.slice(1), next: null, max_resends: 3, retention_days: 30 } });
            return route.fulfill({ json: { notices, next: null, max_resends: 3, retention_days: 30 } });
        }
        const match = path.match(/^\/sis\/ui\/security-notices\/([0-9A-Z]{26})\/(review|confirm)\/$/);
        if (match) {
            const target = notices.find(n => n.id === match[1]);
            if (options.stale && match[2] === 'review') { return route.fulfill({ status: 409, json: {} }); }
            if (match[2] === 'review') return route.fulfill({ json: { operation_id: OPERATION, review_token: 'fictional-token', action: data.action, notice: target } });
            if (confirmFailures > 0) { confirmFailures--; return route.abort('failed'); }
            notices = notices.filter(n => n.id !== match[1]);
            return route.fulfill({ json: { operation_id: OPERATION, notice_id: match[1], action: data.action, resend_number: data.action === 'resend' ? 1 : 0, recorded_at: '2026-08-10T17:00:00Z' } });
        }
        await route.fulfill({ json: path === '/sis/ui/metrics/' ? { cards: [], intake: [], pipeline: [], queue: [] } : {} });
    });
    await page.goto('/admin/workspace/securitynotices/');
    await expect(page.getByRole('heading', { name: 'Uncertain security notices', level: 1 })).toBeVisible();
    return { calls, errors };
}
async function accessible(page) {
    const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
    const layout = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
    expect(layout.scroll).toBeLessThanOrEqual(layout.width);
}
const status = page => page.locator('#security-notice-status');
const writes = calls => calls.filter(call => call.method === 'POST');

test('the list shows kind, owner, masked address and times, never the message', async ({ page }) => {
    const f = await setup(page);
    const first = page.locator(`[data-notice="${FIRST}"]`);
    await expect(first.getByRole('heading', { name: 'Password changed' })).toBeVisible();
    await expect(first).toContainText('Avery Fictional');
    await expect(first).toContainText('a…@example.invalid');
    await expect(first).toContainText('This is the current sign-in email.');
    await expect(first).toContainText('The mail service did not confirm the handoff.');
    await expect(first).toContainText('Resent 0 of 3 times');
    const second = page.locator(`[data-notice="${SECOND}"]`);
    await expect(second).toContainText('as intended for this notice');
    await expect(page.locator('#security-notice-content')).toContainText('discarded 30 days after they were staged');
    await accessible(page);
    expect(writes(f.calls)).toHaveLength(0);
    expect(f.errors).toEqual([]);
});

test('a resend is reviewed with a warning, confirmed once with CSRF and announced', async ({ page }) => {
    const f = await setup(page);
    await page.getByRole('button', { name: 'Resend notice for Avery Fictional' }).click();
    await expect(page.getByRole('heading', { name: 'Resend this notice' })).toBeFocused();
    await expect(page.locator('#security-notice-task')).toContainText('could receive this notice twice');
    await page.getByRole('button', { name: 'Review' }).click();
    await expect(page.locator('#security-notice-reason-error')).toHaveText('Give a reason of up to 500 characters.');
    await expect(page.getByRole('textbox', { name: 'Reason', exact: true })).toHaveAttribute('aria-invalid', 'true');
    await expect(page.getByRole('textbox', { name: 'Reason', exact: true })).toBeFocused();
    await page.getByRole('textbox', { name: 'Reason', exact: true }).fill('  Fictional:   the owner says nothing arrived. ');
    await page.getByRole('button', { name: 'Review' }).click();
    await expect(page.getByRole('button', { name: 'Confirm resend' })).toBeFocused();
    await accessible(page);
    await page.getByRole('button', { name: 'Confirm resend' }).click();
    await expect(status(page)).toContainText('The notice was queued again.');
    await expect(status(page)).toContainText(OPERATION);
    await expect(status(page)).toBeFocused();
    await expect(page.locator(`[data-notice="${FIRST}"]`)).toHaveCount(0);
    const posted = writes(f.calls);
    expect(posted.map(call => call.path.split('/').at(-2))).toEqual(['review', 'confirm']);
    expect(posted.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(posted[0].data).toEqual({ version: 3, action: 'resend', reason: 'Fictional: the owner says nothing arrived.' });
    expect(posted[1].data).toEqual({ version: 3, action: 'resend', reason: 'Fictional: the owner says nothing arrived.', operation_id: OPERATION, review_token: 'fictional-token' });
    expect(f.errors).toEqual([]);
});

test('a lost confirmation reply offers only the identical retry', async ({ page }) => {
    const f = await setup(page, { confirmFailures: 1 });
    await page.getByRole('button', { name: 'Dismiss notice for Avery Fictional' }).click();
    await expect(page.locator('#security-notice-task')).toContainText('Dismissing is final.');
    await page.getByRole('textbox', { name: 'Reason', exact: true }).fill('Fictional: owner confirmed by phone.');
    await page.getByRole('button', { name: 'Review' }).click();
    await page.getByRole('button', { name: 'Confirm dismissal' }).click();
    await expect(status(page)).toHaveText(/could not confirm whether your decision was saved/);
    await expect(page.getByRole('button', { name: 'Confirm dismissal' })).toBeDisabled();
    await page.getByRole('button', { name: 'Retry original request' }).click();
    await expect(status(page)).toContainText('The notice was dismissed.');
    const confirms = writes(f.calls).filter(call => call.path.endsWith('/confirm/'));
    expect(confirms).toHaveLength(2);
    expect(confirms[1].data).toEqual(confirms[0].data);
});

test('the last resend is flagged, a capped notice offers only dismissal, and stale or denied reads say so', async ({ page }) => {
    await setup(page, { notices: [notice(FIRST, { resends: 2, resends_left: 1 }), notice(SECOND, { resends: 3, resends_left: 0 })] });
    await page.getByRole('button', { name: 'Resend notice for Avery Fictional' }).first().click();
    await expect(page.locator('#security-notice-task')).toContainText('This is the last resend allowed.');
    const capped = page.locator(`[data-notice="${SECOND}"]`);
    await expect(capped).toContainText('It can only be dismissed.');
    await expect(capped.getByRole('button', { name: /Resend/ })).toHaveCount(0);

    const stale = await page.context().newPage();
    await setup(stale, { stale: true });
    await stale.getByRole('button', { name: 'Resend notice for Avery Fictional' }).click();
    await stale.getByRole('textbox', { name: 'Reason', exact: true }).fill('Fictional reason');
    await stale.getByRole('button', { name: 'Review' }).click();
    await expect(stale.locator('#security-notice-status')).toHaveText(/changed since it was reviewed/);

    const denied = await page.context().newPage();
    await setup(denied, { denied: true });
    await expect(denied.locator('#security-notice-status')).toHaveText('You do not have access to uncertain security notices.');
    await expect(denied.locator('body')).not.toContainText('FICTIONAL PRIVATE DETAIL');
});

test('pages move forward and back, cancel returns focus, and it reflows by keyboard at 375px', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    const f = await setup(page, { paged: true });
    await page.getByRole('button', { name: 'Next page' }).click();
    await expect(page.locator(`[data-notice="${SECOND}"]`)).toBeVisible();
    expect(f.calls.at(-1).after).toBe('1786294800.' + FIRST);
    await page.getByRole('button', { name: 'First page' }).click();
    const dismiss = page.getByRole('button', { name: 'Dismiss notice for Avery Fictional' });
    await dismiss.focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: 'Dismiss this notice' })).toBeFocused();
    await page.getByRole('button', { name: 'Cancel' }).focus();
    await page.keyboard.press('Enter');
    await expect(dismiss).toBeFocused();
    await expect(page.locator('#security-notice-task')).toHaveCount(0);
    await page.getByRole('button', { name: 'Resend notice for Avery Fictional' }).click();
    await page.getByRole('textbox', { name: 'Reason', exact: true }).focus();
    await page.keyboard.type('Fictional keyboard reason');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm resend' })).toBeFocused();
    await accessible(page);
    await page.keyboard.press('Enter');
    await expect(status(page)).toContainText('The notice was queued again.');
    await accessible(page);
});
