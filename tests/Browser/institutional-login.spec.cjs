const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { spawnSync } = require('node:child_process');
const path = require('node:path');

async function accessible(page) {
    const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}

for (const theme of ['campus-harbor', 'campus-quad', 'campus-horizon']) {
    test(`${theme} institutional controls remain above email Login and reflow with keyboard access`, async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 900 });
        await page.goto(`/login/?guest=1&sso=1&pending=1&theme=${theme}`);
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        const google = page.getByRole('button', { name: 'Continue with Google', exact: true });
        const microsoft = page.getByRole('button', { name: 'Continue with Microsoft', exact: true });
        await expect(google).toBeVisible();
        await expect(microsoft).toBeVisible();
        expect(await google.evaluate(button => !!(button.compareDocumentPosition(document.querySelector('#campus-email'))
            & Node.DOCUMENT_POSITION_FOLLOWING))).toBe(true);
        await google.focus();
        await page.keyboard.press('Tab');
        await expect(microsoft).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(page.getByRole('button', { name: 'Cancel institutional sign-in' })).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(page.getByLabel('Email address', { exact: true })).toBeFocused();
        for (const provider of ['google', 'microsoft']) {
            const form = page.locator(`form[action="/auth/sso/${provider}/start/"]`);
            await expect(form).toHaveAttribute('method', 'post');
            await expect(form.locator('input[type="hidden"][name="continue"]')).toHaveValue('apply');
            expect(await form.locator('input[type="hidden"]').count()).toBeGreaterThan(1);
        }
        await accessible(page);
        if (theme === 'campus-harbor') {
            await google.focus();
            // Capture from the top so an off-screen fixed skip link is not stitched into the full-page image.
            await page.evaluate(() => scrollTo(0, 0));
            await page.screenshot({ path: '/tmp/etsis-sso-http-login-narrow.png', fullPage: true });
        }
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    });
}

for (const notice of ['institutional', 'institutional-cancelled']) {
    test(`${notice} recovery keeps email Login available without blaming password fields`, async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 900 });
        await page.goto(`/login/?guest=1&sso=1&notice=${notice}`);
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await expect(page.getByRole(notice === 'institutional' ? 'alert' : 'status')).toContainText(
            notice === 'institutional' ? 'Institutional sign-in could not be completed' : 'Institutional sign-in was cancelled');
        await expect(page.getByLabel('Email address', { exact: true })).not.toHaveAttribute('aria-invalid', 'true');
        await expect(page.getByLabel('Password', { exact: true })).not.toHaveAttribute('aria-invalid', 'true');
        await expect(page.getByRole('button', { name: 'Login', exact: true })).toBeEnabled();
        await accessible(page);
    });
}

test('disabled providers and prospect Apply offer no institutional account creation', async ({ page }) => {
    await page.goto('/login/?guest=1');
    await expect(page.getByRole('button', { name: /Continue with/ })).toHaveCount(0);
    await page.goto('/register/?guest=1&sso=1');
    await expect(page.getByRole('button', { name: /Continue with/ })).toHaveCount(0);
    await expect(page.getByLabel('Given name')).toBeVisible();
    await expect(page.getByRole('main')).toContainText('Staff accounts must be created by an administrator');
    await accessible(page);
});

for (const [mode, status] of [['limited', 429], ['busy', 503]]) {
    test(`institutional ${mode} response offers accessible private password recovery`, async ({ page }) => {
        const result = spawnSync(process.env.ETSIS_TEST_PHP, [
            '-d', 'memory_limit=64M', 'tests/Support/RegistrationPauseFixture.php', `institutional-${mode}`,
        ], { cwd: path.resolve(__dirname, '../..'), encoding: 'utf8', timeout: 5000,
            maxBuffer: 256 * 1024, env: { ...process.env, XDEBUG_MODE: 'off' } });
        expect(result.status, result.stderr).toBe(0);
        const metadata = JSON.parse(result.stderr);
        expect(metadata.status).toBe(status);
        await page.route('**/fixture/institutional-pause/', route => route.fulfill({
            status, headers: metadata.headers, body: result.stdout,
        }));
        await page.setViewportSize({ width: 320, height: 900 });
        const response = await page.goto('/fixture/institutional-pause/');
        expect(response.headers()['referrer-policy']).toBe('no-referrer');
        expect(response.headers()['cache-control']).toContain('private, no-store');
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        const login = page.getByRole('link', { name: 'Login', exact: true });
        await expect(login).toHaveAttribute('href', '/staff-access/');
        await page.keyboard.press('Tab');
        await expect(page.getByRole('link', { name: 'Skip to account information' })).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(login).toBeFocused();
        await expect(page.getByRole('main')).toContainText('email address and password');
        await expect(page.getByRole('main')).not.toContainText('WORKSPACE');
        await accessible(page);
        expect(await page.locator('script, form, input').count()).toBe(0);
    });
}

test('login CSP permits the fixed provider POST redirect without forwarding a campus cookie or referrer', async ({ page, context }) => {
    // Browser compatibility fixture only. Actual route/CSRF/crypto/session acceptance is verified in PHP.
    // Browser networking stays offline. CDP fulfills every redirect hop, including those Playwright route() skips.
    const campus = 'https://campus.example.invalid';
    const errors = [];
    let providerHeaders;
    await context.setOffline(true);
    page.on('console', message => { if (message.type() === 'error') errors.push(message.text()); });
    await context.addCookies([{ name: 'USERSESSID', value: 'fictional-existing-browser', domain: 'campus.example.invalid',
        path: '/', secure: true, httpOnly: true, sameSite: 'Lax' }]);
    const cdp = await context.newCDPSession(page);
    await cdp.send('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' }] });
    cdp.on('Fetch.requestPaused', async event => {
        const url = new URL(event.request.url);
        const fulfill = (status, headers, body = Buffer.alloc(0)) => cdp.send('Fetch.fulfillRequest', {
            requestId: event.requestId, responseCode: status,
            responseHeaders: Object.entries(headers).map(([name, value]) => ({ name, value })),
            body: Buffer.from(body).toString('base64'),
        });
        if (url.origin === 'https://accounts.google.com') {
            providerHeaders = Object.fromEntries(Object.entries(event.request.headers).map(([key, value]) => [key.toLowerCase(), value]));
            return fulfill(200, { 'content-type': 'text/html' }, '<!doctype html><html lang="en"><title>Fictional provider</title><h1>Fictional provider</h1></html>');
        }
        if (url.origin !== campus) return cdp.send('Fetch.failRequest', { requestId: event.requestId, errorReason: 'BlockedByClient' });
        if (url.pathname === '/auth/sso/google/start/') {
            expect(event.request.method).toBe('POST');
            return fulfill(303, {
                location: 'https://accounts.google.com/o/oauth2/v2/auth?state=fictional-state',
                'referrer-policy': 'no-referrer', 'cache-control': 'private, no-store',
                'set-cookie': '__Host-ETSIS_SSO=fictional-encrypted-fixture; Path=/; Secure; HttpOnly; SameSite=Lax; Max-Age=600',
            });
        }
        const response = await page.request.get(`http://127.0.0.1:8127${url.pathname}${url.search}`);
        const headers = response.headers();
        for (const key of ['content-length', 'transfer-encoding', 'connection']) delete headers[key];
        return fulfill(response.status(), headers, await response.body());
    });
    await page.goto(`${campus}/login/?guest=1&sso=1`);
    await page.getByRole('button', { name: 'Continue with Google' }).click();
    await expect(page).toHaveURL(/^https:\/\/accounts\.google\.com\//);
    await expect(page.getByRole('heading', { name: 'Fictional provider' })).toBeVisible();
    expect(providerHeaders.cookie).toBeUndefined();
    expect(providerHeaders.referer).toBeUndefined();
    const cookie = (await context.cookies(campus)).find(item => item.name === '__Host-ETSIS_SSO');
    expect(cookie).toMatchObject({ secure: true, httpOnly: true, sameSite: 'Lax', path: '/', domain: 'campus.example.invalid' });
    expect(errors).toEqual([]);
});

test('password and institutional sign-in keep only the public section and term on a credential retry', async ({ page }) => {
    const section = '01K00000000000000000000001', term = '01K00000000000000000000002';
    await page.goto('/login/?guest=1&sso=1&notice=credentials&continue=registration&section=' + section
        + '&term=' + term + '&student_id=' + term + '&return_url=https://example.invalid/');
    for (const action of ['/auth/', '/auth/sso/google/start/', '/auth/sso/microsoft/start/']) {
        const form = page.locator('form[action="' + action + '"]');
        for (const [key, value] of Object.entries({ continue: 'registration', section, term })) {
            await expect(form.locator('input[name="' + key + '"]')).toHaveValue(value);
        }
        await expect(form.locator('[name="return_url"], [name="student_id"]')).toHaveCount(0);
    }
    await accessible(page);
});
