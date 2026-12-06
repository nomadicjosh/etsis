'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, review, id } = require('./support/reinstatement-fixture.cjs');
const button = (page, name) => page.getByRole('button', { name, exact: true });
const body = page => page.locator('#drawer-body');
const gate = () => { let arrive, release; return { arrived: new Promise(resolve => { arrive = resolve; }),
    held: new Promise(resolve => { release = resolve; }), arrive: () => arrive(), release: () => release() }; };
const denied = page => expect(body(page)).toContainText('Private workflow details have been cleared');

test('initial history recovery retries only its original page and restores selected attempt focus after return', async ({ page }) => {
    const f = await fixture(page, 'accept', null, null, null, { skipOpen: true }); let first = true;
    await page.route('**/registration-history/', route => first ? (first = false, route.fulfill({ status: 409,
        json: { error: 'Fictional private source details.' } })) : route.fallback());
    await button(page, 'Registration history').click(); await expect(button(page, 'Retry registration history page')).toBeVisible();
    await expect(body(page)).not.toContainText('private source details');
    await button(page, 'Retry registration history page').focus(); await page.keyboard.press('Enter');
    await expect(page.locator('[data-enrollment-history]')).toBeFocused();
    await button(page, 'Reinstate this withdrawal').click(); await button(page, 'Back to registration history').click();
    await expect(page.locator(`[data-enrollment-history="${id(2)}"]`)).toBeFocused();
    expect(f.calls.filter(item => item.path.endsWith('/reinstatement/confirm/'))).toHaveLength(0); expect(f.errors).toEqual([]);
});

test('failed later history pages retry the exact cursor and previous pages preserve removed and unknown distinctions', async ({ page }) => {
    const f = await fixture(page, 'accept', null, null, null, { skipOpen: true, result: (data, path, request) => {
        if (!path.endsWith('/registration-history/')) return data;
        const item = data.items[0]; item.enrollment_id = request.after ? id(4) : id(2);
        item.current_records_removed = !request.after; item.earlier_history_unknown = !!request.after;
        item.status = request.after ? 'W' : 'D'; data.next_after = request.after ? null : id(2); return data;
    } });
    await button(page, 'Registration history').click(); await expect(button(page, 'Next history page')).toBeVisible();
    let first = true;
    await page.route('**/registration-history/', route => first ? (first = false, route.fulfill({ status: 409,
        json: { error: 'Fictional interrupted next page.' } })) : route.fallback());
    await button(page, 'Next history page').click(); await button(page, 'Retry registration history page').click();
    await expect(body(page)).toContainText('Earlier enrollment decisions are unknown');
    await expect(button(page, 'Reinstate this withdrawal')).toHaveCount(0);
    await button(page, 'Previous history page').click(); await expect(body(page)).toContainText('Current records removed during add/drop');
    expect(f.calls.filter(item => item.path.endsWith('/registration-history/')).map(item => item.data.after)).toEqual(['', id(2), '']);
    expect(f.errors).toEqual([]);
});

test('a failed comparison retries its exact reason while explicit revision preserves a newer draft', async ({ page }) => {
    const f = await fixture(page, 'accept'); let count = 0; const requests = [];
    await page.route('**/reinstatement/review/', route => {
        requests.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        return ++count === 1 ? route.fulfill({ status: 503, json: { error: 'Fictional private internals.' } }) : route.fallback();
    });
    await page.getByLabel('Reason for reinstating this withdrawal').fill('  Fictional exact reason.  ');
    await button(page, 'Review reinstatement').click(); await expect(body(page)).toContainText('review could not be read');
    await expect(body(page)).not.toContainText('private internals'); await button(page, 'Refresh reinstatement review').click();
    await expect(button(page, 'Confirm reinstatement')).toBeEnabled(); expect(requests[0]).toEqual(requests[1]);
    await button(page, 'Revise reason').click(); await expect(page.getByLabel('Reason for reinstating this withdrawal')).toHaveValue('Fictional exact reason.');
    expect(f.errors).toEqual([]);
});

for (const stage of ['history', 'review', 'confirm']) for (const status of [401, 403, 404])
    test(`${stage} ${status} clears its private reinstatement context`, async ({ page }) => {
        const f = await fixture(page, 'accept', null, null, null, { skipOpen: stage === 'history' });
        if (stage === 'confirm') await review(page);
        await page.route(stage === 'history' ? '**/registration-history/' : `**/reinstatement/${stage}/`, route =>
            route.fulfill({ status, json: { error: 'Fictional private refusal evidence.' } }));
        if (stage === 'history') await button(page, 'Registration history').click();
        else if (stage === 'review') {
            await page.getByLabel('Reason for reinstating this withdrawal').fill('Fictional reviewed correction');
            await button(page, 'Review reinstatement').click();
        } else await button(page, 'Confirm reinstatement').click();
        if (status === 401) await expect(page).toHaveURL(/\/login\//); else await denied(page);
        await expect(page.locator('body')).not.toContainText('Fictional reviewed correction'); expect(f.errors).toEqual([]);
    });

const badPlans = {
    student: plan => { plan.student.id = id(90); }, section: plan => { plan.section.id = id(90); },
    enrollment: plan => { plan.enrollment_id = id(90); }, status: plan => { plan.restored_status = 'W'; },
    quantities: plan => { plan.attempted_milli = '3000'; }, eligibility: plan => { plan.can_confirm = 'true'; },
    finance: plan => { plan.financial_effect = 'new_charge'; },
    preservation: plan => { plan.registered_credit_restoration = { original_milli: 3000, registered_milli: null, correction_count: 1 }; },
};
for (const [name, mutate] of Object.entries(badPlans)) test(`mismatched ${name} comparison fails closed`, async ({ page }) => {
    const f = await fixture(page, 'accept', null, null, null, { result: (data, path) => {
        if (path.endsWith('/reinstatement/review/')) mutate(data); return data;
    } });
    await page.getByLabel('Reason for reinstating this withdrawal').fill('Fictional rejected source.'); await button(page, 'Review reinstatement').click();
    await denied(page); expect(f.calls.filter(item => item.path.endsWith('/reinstatement/confirm/'))).toHaveLength(0); expect(f.errors).toEqual([]);
});

for (const [field, value] of Object.entries({ operation_id: id(90), enrollment_id: id(90), academic_credit_id: 'invalid', status: 'W' }))
    test(`accepted ${field} mismatch cannot claim original restoration`, async ({ page }) => {
        const f = await fixture(page, 'accept', null, null, null, { result: (data, path) => {
            if (path.endsWith('/reinstatement/confirm/')) data[field] = value; return data;
        } });
        await review(page); await button(page, 'Confirm reinstatement').click(); await denied(page); expect(f.errors).toEqual([]);
    });

for (const status of [409, 422]) test(`definite ${status} refusal disables the old command until deliberate new comparison`, async ({ page }) => {
    const f = await fixture(page, 'accept'); await review(page); let first = true;
    await page.route('**/reinstatement/confirm/', route => first ? (first = false, route.fulfill({ status,
        json: { error: 'Fictional private changed source.' } })) : route.fallback());
    await button(page, 'Confirm reinstatement').click(); await expect(button(page, 'Confirm reinstatement')).toBeDisabled();
    await expect(button(page, 'Revise reason')).toBeEnabled(); await button(page, 'Refresh reinstatement review').click();
    await expect(button(page, 'Confirm reinstatement')).toBeEnabled(); await button(page, 'Confirm reinstatement').click();
    await expect(body(page)).toContainText('original accepted reinstatement result'); expect(f.errors).toEqual([]);
});

test('uncertain confirmation locks reason, refresh, returns and dismissal while preserving exactly one command', async ({ page }) => {
    const f = await fixture(page); await review(page); await button(page, 'Confirm reinstatement').click();
    await expect(button(page, 'Retry original request')).toBeEnabled();
    for (const label of ['Revise reason', 'Refresh reinstatement review', 'Back to registration history']) await expect(button(page, label)).toBeDisabled();
    await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeVisible();
    await button(page, 'Retry original request').click(); await expect(body(page)).toContainText('original accepted reinstatement result');
    const commands = f.calls.filter(item => item.path.endsWith('/reinstatement/confirm/'));
    expect(commands).toHaveLength(2); expect(commands[0].data).toEqual(commands[1].data);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
});

for (const status of [200, 403]) test(`a superseded ${status} review cannot replace a newer reason`, async ({ page }) => {
    const f = await fixture(page, 'accept'), held = gate(); let count = 0;
    await page.route('**/reinstatement/review/', async route => {
        if (++count > 1) return route.fallback(); const response = status === 200 ? await route.fetch() : null;
        held.arrive(); await held.held; return response ? route.fulfill({ response }) : route.fulfill({ status: 403, json: { error: 'Fictional older refusal.' } });
    });
    await page.getByLabel('Reason for reinstating this withdrawal').fill('Fictional older reason.'); await button(page, 'Review reinstatement').click(); await held.arrived;
    await button(page, 'Revise reason').click(); await page.getByLabel('Reason for reinstating this withdrawal').fill('Fictional newer reason.');
    await button(page, 'Review reinstatement').click(); await expect(button(page, 'Confirm reinstatement')).toBeEnabled();
    const returned = page.waitForResponse(reply => reply.url().endsWith('/reinstatement/review/')); held.release(); await returned;
    await expect(body(page)).toContainText('Fictional newer reason.'); await expect(button(page, 'Confirm reinstatement')).toBeEnabled(); expect(f.errors).toEqual([]);
});

for (const lifecycle of ['hidden', 'detached', 'pagehide']) test(`${lifecycle} suppresses late reinstatement and retained controls`, async ({ page }) => {
    const f = await fixture(page, 'accept'); await review(page); const held = gate();
    await page.route('**/reinstatement/confirm/', async route => { held.arrive(); await held.held; return route.fallback(); });
    await button(page, 'Confirm reinstatement').click(); await held.arrived;
    await page.evaluate(mode => {
        const root = document.querySelector('.registration-change'); window.retiredReinstatement = { root, controls: [...root.querySelectorAll('button')] };
        if (mode === 'hidden') root.hidden = true; else if (mode === 'detached') root.remove(); else window.dispatchEvent(new PageTransitionEvent('pagehide'));
    }, lifecycle);
    const returned = page.waitForResponse(reply => reply.url().endsWith('/reinstatement/confirm/')); held.release(); await returned;
    const before = f.calls.filter(item => item.path.includes('/reinstatement/')).length;
    await page.evaluate(() => { const { root, controls } = window.retiredReinstatement; root.hidden = false; document.querySelector('#drawer-body').append(root);
        for (const control of controls) { root.append(control); control.disabled = false; control.click(); } });
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    expect(f.calls.filter(item => item.path.includes('/reinstatement/')).length).toBe(before); expect(f.errors).toEqual([]);
});

for (const source of ['student', 'duplicate', 'cursor']) test(`history ${source} mismatch clears retained private rows`, async ({ page }) => {
    const f = await fixture(page, 'accept', null, null, null, { skipOpen: true, result: (data, path) => {
        if (path.endsWith('/registration-history/')) {
            if (source === 'student') data.items[0].student_id = id(90);
            if (source === 'duplicate') data.items.push({ ...data.items[0] });
            if (source === 'cursor') data.next_after = id(90);
        } return data;
    } });
    await button(page, 'Registration history').click(); await denied(page); expect(f.errors).toEqual([]);
});

test('manual history paging stops at fifty pages and deliberate refresh restarts discovery', async ({ page }) => {
    let reads = 0;
    const f = await fixture(page, 'accept', null, null, null, { skipOpen: true, result: (data, path, request) => {
        if (path.endsWith('/registration-history/')) { reads++; const next = request.after ? Number(request.after) + 1 : 2;
            data.items[0].enrollment_id = id(next); data.next_after = id(next); }
        return data;
    } });
    await button(page, 'Registration history').click(); for (let pageNumber = 1; pageNumber < 50; pageNumber++) await button(page, 'Next history page').click();
    await expect(body(page)).toContainText('page limit was reached'); await expect(button(page, 'Next history page')).toHaveCount(0);
    await button(page, 'Refresh registration history').click(); await expect(button(page, 'Next history page')).toBeVisible();
    expect(reads).toBe(51); expect(f.errors).toEqual([]);
});

for (const phase of ['history', 'confirmation']) test(`${phase} keyboard recovery reflows with measured doubled text at 320 pixels`, async ({ page }) => {
    const f = await fixture(page, 'retry', null, null, null, { skipOpen: phase === 'history' });
    if (phase === 'history') {
        let first = true; await page.route('**/registration-history/', route => first ? (first = false,
            route.fulfill({ status: 409, json: { error: 'Fictional read interruption.' } })) : route.fallback());
        await button(page, 'Registration history').click();
    } else { await review(page); await button(page, 'Confirm reinstatement').click(); }
    const retry = button(page, phase === 'history' ? 'Retry registration history page' : 'Retry original request'); await expect(retry).toBeEnabled();
    const before = await retry.evaluate(element => parseFloat(getComputedStyle(element).fontSize)); await page.setViewportSize({ width: 320, height: 900 });
    await page.evaluate(() => { const root = document.documentElement; root.style.setProperty('font-size', `${parseFloat(getComputedStyle(root).fontSize) * 2}px`, 'important'); });
    await expect.poll(() => retry.evaluate(element => parseFloat(getComputedStyle(element).fontSize))).toBeGreaterThanOrEqual(before * 1.99);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await retry.scrollIntoViewIfNeeded(); if (phase === 'confirmation') await page.screenshot({ path: 'test-results/reinstatement-recovery-320-double.png' });
    await retry.focus(); await page.keyboard.press('Enter');
    await expect(body(page)).toContainText(phase === 'history' ? 'Recorded enrollment decisions' : 'original accepted reinstatement result'); expect(f.errors).toEqual([]);
});
