'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, review, id, section, entry } = require('./support/waitlist-bypass-fixture.cjs');
const button = (page, name) => page.getByRole('button', { name, exact: true });
const denied = page => expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
const gate = () => { let release, arrive; return { held: new Promise(resolve => { release = resolve; }),
    arrived: new Promise(resolve => { arrive = resolve; }), release: () => release(), arrive: () => arrive() }; };

test('a failed bypass read retries the same selected request and reason without sending registration', async ({ page }) => {
    const f = await fixture(page); let first = true;
    await page.route('**/bypass/review/', route => first ? (first = false, route.fulfill({ status: 409,
        json: { error: 'Fictional private source details must not be displayed.' } })) : route.fallback());
    await review(page, 'Fictional original reason');
    await expect(page.locator('#drawer-body')).toContainText('queue or registration details changed');
    await expect(page.locator('#drawer-body')).not.toContainText('must not be displayed');
    await button(page, 'Revise reason').click();
    await expect(page.getByLabel('Institutional reason for this bypass')).toHaveValue('Fictional original reason');
    await review(page, 'Fictional original reason');
    await expect(button(page, 'Confirm bypass and register')).toBeEnabled();
    expect(f.calls.filter(call => call.path.endsWith('/bypass/review/')).at(-1).data).toMatchObject({ entry_id: entry, reason: 'Fictional original reason' });
    expect(f.calls.filter(call => call.path.endsWith('/bypass/confirm/'))).toHaveLength(0);
});

test('a temporary review failure retries the exact original reason and request', async ({ page }) => {
    const f = await fixture(page), submissions = [];
    await page.route('**/bypass/review/', route => {
        submissions.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        if (submissions.length === 1) return route.fulfill({ status: 503, json: { error: 'Fictional private upstream detail.' } });
        return route.fallback();
    });
    await review(page, 'Fictional exact recovery reason');
    await expect(page.locator('#drawer-body')).toContainText('bypass review could not be read');
    await expect(page.locator('#drawer-body')).not.toContainText('private upstream');
    await button(page, 'Refresh bypass review').click();
    await expect(button(page, 'Confirm bypass and register')).toBeEnabled();
    expect(submissions).toHaveLength(2); expect(submissions[0]).toEqual(submissions[1]); expect(f.errors).toEqual([]);
});

for (const unknown of [false, true]) test(`${unknown ? 'unknown' : 'zero'} credits and charges retain their distinct meaning`, async ({ page }) => {
    const f = await fixture(page, { blocked: unknown, reviewResult: plan => {
        plan.student.credits_milli = unknown ? null : 0;
        plan.student.charges = { total_minor: unknown ? null : 0, currency: unknown ? null : 'USD', items: [], problems: [] };
        return plan;
    } });
    await review(page);
    const credits = page.locator('.registration-change dt').filter({ hasText: /^Academic credits$/ }).locator('xpath=following-sibling::dd[1]');
    await expect(credits).toHaveText(unknown ? 'Unavailable' : '0');
    await expect(page.locator('#drawer-body')).toContainText(unknown ? 'Total new charges: Unavailable' : 'Total new charges: $0.00');
    await expect(page.locator('#drawer-body')).not.toContainText(/\bnull\b/);
    if (unknown) await expect(button(page, 'Confirm bypass and register')).toBeDisabled();
    else await expect(button(page, 'Confirm bypass and register')).toBeEnabled();
    expect(f.errors).toEqual([]);
});

test('uncertain bypasses lock revision, queue return and dismissal until exact original recovery', async ({ page }) => {
    const f = await fixture(page, { confirmStatus: 503 }); await review(page);
    await button(page, 'Confirm bypass and register').click();
    await expect(button(page, 'Retry original request')).toBeEnabled();
    for (const label of ['Revise reason', 'Refresh bypass review', 'Back to queue']) await expect(button(page, label)).toBeDisabled();
    await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeVisible();
    await page.getByRole('link', { name: 'Students', exact: true }).first().evaluate(element => element.click());
    await expect(button(page, 'Retry original request')).toBeVisible();
    await button(page, 'Retry original request').click();
    await expect(page.locator('#drawer-body')).toContainText('original accepted registration result');
    const commands = f.calls.filter(call => call.path.endsWith('/bypass/confirm/'));
    expect(commands).toHaveLength(2); expect(commands[0].data).toEqual(commands[1].data);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

for (const status of [409, 422]) test(`a refused ${status} confirmation needs deliberate fresh comparison`, async ({ page }) => {
    const f = await fixture(page, { confirmStatus: status }); await review(page, 'Fictional retained reason');
    await button(page, 'Confirm bypass and register').click();
    await expect(button(page, 'Confirm bypass and register')).toBeDisabled();
    await expect(button(page, 'Revise reason')).toBeEnabled();
    await button(page, 'Refresh bypass review').click();
    await expect(button(page, 'Confirm bypass and register')).toBeEnabled();
    await expect(page.locator('#drawer-body')).toContainText('Fictional retained reason');
    await button(page, 'Confirm bypass and register').click();
    await expect(page.locator('#drawer-body')).toContainText('original accepted registration result');
    expect(f.calls.filter(call => call.path.endsWith('/bypass/confirm/')).at(-1).data.review_token).toBe('fictional-bypass-proof-2');
});

for (const stage of ['review', 'confirm']) for (const status of [401, 403, 404])
    test(`a ${status} ${stage} clears private bypass details and retained actions`, async ({ page }) => {
        const f = await fixture(page); if (stage === 'confirm') await review(page);
        await page.evaluate(() => { window.retiredBypassControls = [...document.querySelectorAll('#drawer-body button')]; });
        await page.route(`**/bypass/${stage}/`, route => route.fulfill({ status, json: { error: 'Fictional private failure.' } }));
        if (stage === 'review') await review(page); else await button(page, 'Confirm bypass and register').click();
        if (status === 401) {
            await expect(page).toHaveURL(/\/login\//);
            await expect(page.locator('body')).not.toContainText('Fictional <b>institutional</b> reason');
            expect(f.errors).toEqual([]); return;
        }
        await denied(page);
        await expect(page.locator('#drawer-body')).not.toContainText('Fictional <b>institutional</b> reason');
        const count = f.calls.filter(call => call.path.includes('/bypass/')).length;
        await page.evaluate(() => {
            const bin = document.createElement('div'); document.body.append(bin);
            for (const control of window.retiredBypassControls) { bin.append(control); control.click(); }
        });
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        expect(f.calls.filter(call => call.path.includes('/bypass/')).length).toBe(count);
        expect(f.errors).toEqual([]);
    });

const badSources = {
    section: plan => { plan.section.id = id(300); }, student: plan => { plan.student.id = id(300); },
    entry: plan => { plan.entry_id = id(300); }, reason: plan => { plan.reason = 'Fictional different reason'; },
    charges: plan => { plan.student.charges.total_minor = '15000'; },
    eligibility: plan => { plan.can_confirm = 'true'; },
};
for (const [label, mutate] of Object.entries(badSources)) test(`mismatched ${label} review fails closed`, async ({ page }) => {
    const f = await fixture(page, { reviewResult: plan => { mutate(plan); return plan; } }); await review(page);
    await denied(page); await expect(button(page, 'Confirm bypass and register')).toHaveCount(0);
    expect(f.calls.filter(call => call.path.endsWith('/bypass/confirm/'))).toHaveLength(0); expect(f.errors).toEqual([]);
});
for (const [label, change] of Object.entries({ operation_id: id(300), entry_id: id(300), enrollment_id: 'invalid', accepted_position: 25 }))
    test(`mismatched accepted ${label} cannot report completion`, async ({ page }) => {
        const f = await fixture(page, { confirmResult: receipt => ({ ...receipt, [label]: change }) }); await review(page);
        await button(page, 'Confirm bypass and register').click(); await denied(page);
        await expect(page.locator('#drawer-body')).not.toContainText('Registration completed'); expect(f.errors).toEqual([]);
    });

for (const status of [200, 403]) test(`a superseded ${status} review cannot replace a revised reason`, async ({ page }) => {
    const held = gate(), f = await fixture(page, { delayReview: async count => { if (status === 200 && count === 1) { held.arrive(); await held.held; } } });
    if (status === 403) await page.route('**/bypass/review/', async route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (data.reason !== 'Fictional old reason') return route.fallback();
        held.arrive(); await held.held; return route.fulfill({ status: 403, json: { error: 'Fictional older refusal.' } });
    });
    await review(page, 'Fictional old reason'); await held.arrived;
    await button(page, 'Revise reason').click(); await review(page, 'Fictional newer reason');
    await expect(button(page, 'Confirm bypass and register')).toBeEnabled();
    const returned = page.waitForResponse(response => response.url().endsWith('/bypass/review/'));
    held.release(); await returned;
    await expect(page.locator('#drawer-body')).toContainText('Fictional newer reason');
    await expect(button(page, 'Confirm bypass and register')).toBeEnabled(); expect(f.errors).toEqual([]);
});

for (const lifecycle of ['hidden', 'detached', 'pagehide']) test(`${lifecycle} suppresses pending bypass confirmations and retained controls`, async ({ page }) => {
    const f = await fixture(page); await review(page);
    const held = gate();
    await page.route('**/bypass/confirm/', async route => { held.arrive(); await held.held; return route.fallback(); });
    await button(page, 'Confirm bypass and register').click(); await held.arrived;
    await page.evaluate(mode => {
        const root = document.querySelector('.registration-change');
        window.retiredBypass = { root, controls: [...root.querySelectorAll('button')] };
        if (mode === 'hidden') root.hidden = true;
        else if (mode === 'detached') root.remove();
        else window.dispatchEvent(new PageTransitionEvent('pagehide'));
    }, lifecycle);
    const returned = page.waitForResponse(response => response.url().endsWith('/bypass/confirm/'));
    held.release(); await returned;
    await page.evaluate(() => {
        const { root, controls } = window.retiredBypass; root.hidden = false;
        document.querySelector('#drawer-body').append(root);
        for (const control of controls) { root.append(control); control.disabled = false; control.click(); }
    });
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    expect(f.calls.filter(call => call.path.endsWith('/bypass/confirm/'))).toHaveLength(1);
    await expect(page.locator('#drawer-body')).not.toContainText('original accepted registration result'); expect(f.errors).toEqual([]);
});

test('keyboard original recovery reflows at 320 pixels with measured doubled text', async ({ page }) => {
    const f = await fixture(page, { confirmStatus: 503 }); await review(page);
    await button(page, 'Confirm bypass and register').click(); await expect(button(page, 'Retry original request')).toBeEnabled();
    const before = await button(page, 'Retry original request').evaluate(element => parseFloat(getComputedStyle(element).fontSize));
    await page.setViewportSize({ width: 320, height: 900 });
    await page.evaluate(() => { const root = document.documentElement; root.style.setProperty('font-size', `${parseFloat(getComputedStyle(root).fontSize) * 2}px`, 'important'); });
    await expect.poll(() => button(page, 'Retry original request').evaluate(element => parseFloat(getComputedStyle(element).fontSize))).toBeGreaterThanOrEqual(before * 1.99);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => item.id)).toEqual([]);
    await button(page, 'Retry original request').scrollIntoViewIfNeeded();
    await page.screenshot({ path: 'test-results/waitlist-bypass-recovery-320-double.png' });
    await button(page, 'Retry original request').focus(); await page.keyboard.press('Enter');
    await expect(page.locator('#drawer-body')).toContainText('original accepted registration result');
    expect(f.errors).toEqual([]);
});

test('missing bypass receipt preserves the pending command and a later check does not repeat registration', async ({ page }) => {
    const f = await fixture(page, { confirmStatus: 503 });
    await review(page);
    await button(page, 'Confirm bypass and register').click();
    const command = f.calls.find(call => call.path.endsWith('/bypass/confirm/')).data;
    const reads = [];
    await page.route('**/bypass/receipts/*/', route => {
        reads.push(route.request().method());
        return reads.length === 1 ? route.fulfill({ status: 404, json: { error: 'Fictional internal detail' } })
            : route.fulfill({ json: { operation_id: command.operation_id, section_id: section,
                student_id: command.student_id, entry_id: entry, enrollment_id: id(99), accepted_position: 26 } });
    });
    await button(page, 'Check saved waitlist bypass').click();
    await expect(page.locator('#drawer-body')).toContainText('The saved waitlist bypass could not be checked');
    await expect(button(page, 'Revise reason')).toBeDisabled();
    await button(page, 'Check saved waitlist bypass').press('Enter');
    await expect(page.locator('#drawer-body')).toContainText('original accepted registration result');
    expect(f.calls.filter(call => call.path.endsWith('/bypass/confirm/'))).toHaveLength(1);
    expect(reads).toEqual(['GET', 'GET']);
    expect(f.errors).toEqual([]);
});

test('a mismatched bypass receipt clears the private finder at narrow width', async ({ page }) => {
    const f = await fixture(page);
    await button(page, 'Back to queue').click();
    await button(page, 'Find a saved waitlist bypass').press('Enter');
    const reference = page.getByLabel('Waitlist bypass reference', { exact: true });
    await expect(reference).toBeFocused();
    await page.setViewportSize({ width: 320, height: 812 });
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => v.id)).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await reference.fill(id(21));
    await page.route('**/bypass/receipts/*/', route => route.fulfill({ json: { operation_id: id(22),
        section_id: section, student_id: f.student, entry_id: entry, enrollment_id: id(99), accepted_position: 26 } }));
    await button(page, 'Check saved waitlist bypass').press('Enter');
    await denied(page);
    await expect(reference).toHaveCount(0);
    expect(f.calls.some(call => call.path.endsWith('/bypass/confirm/'))).toBe(false);
    expect(f.errors).toEqual([]);
});
