const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { id, token, publicFixture, ownerFixture } = require('./support/payer-fixture.cjs');
const body = page => page.locator('#campus-dialog-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const consent = page => body(page).getByLabel('I agree to share this limited term-account billing access.', { exact: true });
const action = kind => ({ create: 'Create payer link', regenerate: 'Regenerate payer link', revoke: 'Revoke payer link' }[kind]);
const gate = () => { let release; const promise = new Promise(resolve => { release = resolve; }); return { promise, release }; };
const count = (s, ending) => s.calls.filter(c => c.path.endsWith(ending)).length;
async function review(page, kind) {
    if (kind !== 'revoke') await consent(page).check();
    await button(page, action(kind)).click(); await expect(button(page, 'Confirm link change')).toBeVisible();
    await expect(button(page, 'Confirm link change')).toBeFocused();
}
for (const kind of ['create', 'regenerate', 'revoke']) {
    for (const accepted of [false, true]) test(`${kind} retains its original proof through ${accepted ? 'accepted-command current-read conflict' : 'unknown confirmation'} and protects the owner modal`, async ({ page }) => {
        const s = await ownerFixture(page, kind !== 'create'); await review(page, kind);
        s.faults[accepted ? 'current' : 'commit'] = accepted ? 409 : 503;
        await button(page, 'Confirm link change').click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
        await expect(consent(page)).toBeDisabled(); await expect(button(page, action(kind))).toBeDisabled();
        await expect(button(page, 'Refresh payment link details')).toBeDisabled();
        if (kind !== 'create') { await expect(button(page, 'Copy payment link')).toBeDisabled(); await expect(body(page).getByLabel('Reusable payment link', { exact: true })).toBeDisabled(); }
        await page.keyboard.press('Escape'); await page.getByRole('button', { name: 'Close details', exact: true }).click(); await expect(retry).toBeVisible();
        const path = page.url(); await page.locator('a[href="/portal/student/"]').first().dispatchEvent('click'); expect(page.url()).toBe(path);
        await page.getByRole('button', { name: 'Share a payment link', exact: true }).dispatchEvent('click'); await expect(retry).toBeVisible();
        expect(await page.evaluate(() => { const e = new Event('beforeunload', { cancelable: true }); window.dispatchEvent(e); return e.defaultPrevented; })).toBe(true);
        s.faults = {}; await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
        const calls = s.calls.filter(c => c.path.endsWith('/payer-link/confirm/')); expect(calls).toHaveLength(2); expect(calls[1].data).toEqual(calls[0].data);
        expect(s.accepted.size).toBe(1); expect(s.errors).toEqual([]);
    });
    test(`${kind} retains consent and rejected comparison through failed refresh before a fresh review`, async ({ page }) => {
        const s = await ownerFixture(page, kind !== 'create'); await review(page, kind); s.faults.commit = 409;
        await button(page, 'Confirm link change').click(); await expect(button(page, 'Confirm link change')).toBeDisabled();
        s.faults.current = 503; await button(page, 'Refresh payment link details').click();
        await expect(button(page, 'Refresh payment link details')).toBeEnabled(); await expect(button(page, 'Confirm link change')).toBeDisabled(); await expect(button(page, action(kind))).toBeDisabled();
        if (kind !== 'revoke') await expect(consent(page)).toBeChecked();
        s.faults = {}; s.version++; await button(page, 'Refresh payment link details').click(); await expect(button(page, action(kind))).toBeEnabled();
        if (kind !== 'revoke') await expect(consent(page)).toBeChecked();
        await review(page, kind); await button(page, 'Confirm link change').click(); await expect(button(page, 'Confirm link change')).toHaveCount(0);
        const calls = s.calls.filter(c => c.path.endsWith('/payer-link/confirm/')); expect(calls[1].data).not.toEqual(calls[0].data); expect(s.errors).toEqual([]);
    });
    test(`${kind} clears the private link after its required current read loses authority`, async ({ page }) => {
        const s = await ownerFixture(page, kind !== 'create'); await review(page, kind); s.faults.current = 403;
        await button(page, 'Confirm link change').click(); await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page).getByRole('textbox')).toHaveCount(0); await expect(consent(page)).toHaveCount(0);
        await expect(body(page)).not.toContainText('Fictional private upstream diagnostic'); expect(s.errors).toEqual([]);
    });
}
for (const status of [401, 403, 404]) test(`initial owner link denial ${status} clears controls and private diagnostics`, async ({ page }) => {
    const s = await ownerFixture(page, true, { faults: { current: status } });
    if (status === 401) await expect(page).toHaveURL(/\/login\/$/);
    else await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page).getByRole('textbox')).toHaveCount(0); await expect(body(page)).not.toContainText('Fictional private upstream diagnostic'); expect(s.errors).toEqual([]);
});
for (const [index, alter] of [r => ({ ...r, account_id: id(99) }), r => ({ ...r, term_id: id(99) }), r => ({ ...r, url: `https://campus.example.invalid/payer/#${id(99)}.${'a'.repeat(43)}` })].entries()) {
    test(`owner current-source mismatch ${index} clears its displayed link`, async ({ page }) => {
        const s = await ownerFixture(page, true); s.alter = alter; await button(page, 'Refresh payment link details').click();
        await expect(body(page)).toContainText('Private workflow details have been cleared'); await expect(body(page).getByRole('textbox')).toHaveCount(0); expect(s.errors).toEqual([]);
    });
}
for (const stage of ['current', 'review', 'commit']) test(`late owner ${stage} cannot restore a closed or replaced link task`, async ({ page }) => {
    const g = gate(), s = await ownerFixture(page, true, stage === 'current' ? { gates: { current: g.promise } } : {});
    if (stage === 'review') { s.gates.review = g.promise; await consent(page).check(); await button(page, 'Regenerate payer link').click(); }
    if (stage === 'commit') { await review(page, 'regenerate'); s.gates.commit = g.promise; await button(page, 'Confirm link change').click(); }
    const ending = { current: '/payer-link/', review: '/payer-link/review/', commit: '/payer-link/confirm/' }[stage];
    await expect.poll(() => count(s, ending)).toBeGreaterThan(0); const before = s.calls.length;
    if (stage === 'commit') await body(page).evaluate(e => e.replaceChildren());
    else await page.getByRole('button', { name: 'Close details', exact: true }).click();
    const response = page.waitForResponse(r => r.url().endsWith(ending)); g.release(); await response; await page.waitForLoadState('networkidle');
    await expect(button(page, 'Confirm link change')).toHaveCount(0); await expect(body(page).getByRole('textbox')).toHaveCount(0);
    expect(s.calls.slice(before)).toEqual([]); expect(s.errors).toEqual([]);
});
test('pending owner refresh freezes inputs and obsolete confirmation while a late comparison is ignored', async ({ page }) => {
    const s = await ownerFixture(page, true), comparison = gate(), current = gate(); s.gates.review = comparison.promise;
    await consent(page).check(); await button(page, 'Regenerate payer link').click(); await expect.poll(() => count(s, '/payer-link/review/')).toBe(1);
    s.gates.current = current.promise; await button(page, 'Refresh payment link details').click(); await expect(consent(page)).toBeDisabled();
    await button(page, 'Revoke payer link').dispatchEvent('click');
    const response = page.waitForResponse(r => r.url().endsWith('/payer-link/review/')); comparison.release(); await response;
    await expect(button(page, 'Confirm link change')).toHaveCount(0); await expect(button(page, 'Regenerate payer link')).toBeDisabled(); expect(count(s, '/payer-link/review/')).toBe(1);
    delete s.gates.current; current.release(); await expect(consent(page)).toBeEnabled(); await expect(consent(page)).toBeChecked(); expect(s.errors).toEqual([]);
});
test('changing consent invalidates a pending owner comparison', async ({ page }) => {
    const s = await ownerFixture(page, true), g = gate(); s.gates.review = g.promise;
    await consent(page).check(); await button(page, 'Regenerate payer link').click(); await expect.poll(() => count(s, '/payer-link/review/')).toBe(1);
    await consent(page).uncheck(); const response = page.waitForResponse(r => r.url().endsWith('/payer-link/review/')); g.release(); await response;
    await expect(button(page, 'Confirm link change')).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('owner link retry remains keyboard accessible at 320 pixels and twice the text size', async ({ page }) => {
    const s = await ownerFixture(page, true); await review(page, 'regenerate'); s.faults.commit = 503; await button(page, 'Confirm link change').click();
    const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled(); await page.setViewportSize({ width: 320, height: 1000 });
    const size = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize)); await page.locator('html').evaluate(e => e.style.setProperty('font-size', '200%', 'important'));
    await expect.poll(() => retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
    expect((await new AxeBuilder({ page }).include('#campus-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
    await retry.scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-payer-link-recovery.png', mask: [body(page).getByLabel('Reusable payment link', { exact: true })] });
    s.faults = {}; await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0); expect(s.errors).toEqual([]);
});
for (const latestDenied of [false, true]) test(`an older payer ${latestDenied ? 'success cannot restore a newer denied balance' : 'denial cannot clear newer limited access'}`, async ({ page }) => {
    const s = await publicFixture(page), g = gate(); s.queues.state = [{ gate: g.promise, ...(latestDenied ? {} : { status: 403 }) }, latestDenied ? { status: 403 } : { json: { term_label: 'Fictional newer term', due_minor: 2345 } }];
    const refresh = page.getByRole('button', { name: 'Refresh payment status', exact: true }), before = count(s, '/state/');
    await refresh.click(); await expect.poll(() => count(s, '/state/')).toBe(before + 1); await refresh.dispatchEvent('click');
    if (latestDenied) await expect(page.locator('#payer-content')).toBeEmpty(); else await expect(page.locator('#payer-content')).toContainText('Fictional newer term');
    const response = page.waitForResponse(r => r.url().endsWith('/payer/api/state/')); g.release(); await response; await page.waitForLoadState('networkidle');
    if (latestDenied) { await expect(page.locator('#payer-content')).toBeEmpty(); await expect(page.locator('#payer-feedback')).not.toContainText('Fictional private upstream diagnostic'); }
    else { await expect(page.locator('#payer-content')).toContainText('Fictional newer term'); await expect(page.locator('#payer-feedback')).toBeEmpty(); }
    expect(s.errors).toEqual([]);
});
test('a new fragment in the same payer tab is removed immediately and exchanges are serialized to the latest link', async ({ page }) => {
    const s = await publicFixture(page), first = gate(), latest = gate(), before = count(s, '/session/'); s.queues.session = [{ gate: first.promise }, { gate: latest.promise }];
    const change = value => page.evaluate(value => { location.hash = value; }, value);
    await change('fictional-first-link'); await expect.poll(() => count(s, '/session/')).toBe(before + 1); await expect(page).toHaveURL(/\/payer\/$/);
    await change('fictional-superseded-link'); await expect(page).toHaveURL(/\/payer\/$/);
    await change('fictional-latest-link'); await expect(page).toHaveURL(/\/payer\/$/); expect(count(s, '/session/')).toBe(before + 1);
    await expect(page.getByLabel('Payment amount', { exact: true })).toHaveCount(0); const reads = count(s, '/state/');
    first.release(); await expect.poll(() => count(s, '/session/')).toBe(before + 2); expect(count(s, '/state/')).toBe(reads);
    latest.release(); await expect(page.getByLabel('Payment amount', { exact: true })).toBeVisible();
    expect(s.calls.filter(c => c.path.endsWith('/session/')).map(c => c.data.token)).toEqual([token, 'fictional-first-link', 'fictional-latest-link']);
    expect(await page.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]); expect(s.errors).toEqual([]);
});
test('failed same-tab payer exchange clears earlier balance and suppresses server diagnostics', async ({ page }) => {
    const s = await publicFixture(page); s.replies.session = { status: 403 }; await page.evaluate(() => { location.hash = 'fictional-invalid-link'; });
    await expect(page.locator('#payer-content')).toBeEmpty(); await expect(page.locator('#payer-feedback .alert')).toBeVisible();
    await expect(page.locator('#payer-feedback')).not.toContainText('Fictional private upstream diagnostic'); expect(new URL(page.url()).hash).toBe(''); expect(s.errors).toEqual([]);
});
test('page departure clears payer details and ignores a delayed current read', async ({ page }) => {
    const s = await publicFixture(page), g = gate(); s.replies.state = { gate: g.promise };
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click(); await expect.poll(() => count(s, '/state/')).toBe(2);
    await page.evaluate(() => window.dispatchEvent(new Event('pagehide'))); await expect(page.locator('#payer-content')).toBeEmpty();
    const response = page.waitForResponse(r => r.url().endsWith('/payer/api/state/')); g.release(); await response; await page.waitForLoadState('networkidle');
    await expect(page.locator('#payer-content')).toBeEmpty(); await expect(page.locator('#payer-feedback')).toBeEmpty(); expect(s.errors).toEqual([]);
});
for (const resume of [false, true]) test(`a delayed ${resume ? 'resumed' : 'new'} payer checkout cannot redirect a replaced link view`, async ({ page }) => {
    const s = await publicFixture(page), g = gate(); s.replies.checkout = { gate: g.promise };
    let redirects = 0; await page.route('https://checkout.stripe.com/**', route => { redirects++; return route.fulfill({ body: 'Fictional provider' }); });
    if (resume) {
        s.phase = 'open'; await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
        await page.getByRole('button', { name: 'Resume original checkout', exact: true }).click();
    } else {
        await page.getByRole('button', { name: 'Review payment', exact: true }).click(); await page.getByRole('button', { name: 'Continue to secure checkout', exact: true }).click();
    }
    await expect.poll(() => count(s, '/checkout/')).toBe(1);
    await page.evaluate(() => { location.hash = 'fictional-replacement-link'; }); await expect.poll(() => count(s, '/session/')).toBe(2);
    const response = page.waitForResponse(r => r.url().endsWith('/payer/api/checkout/')); g.release(); await response; await page.waitForLoadState('networkidle');
    expect(redirects).toBe(0); await expect(page).toHaveURL(/\/payer\/$/); expect(s.errors).toEqual([]);
});
