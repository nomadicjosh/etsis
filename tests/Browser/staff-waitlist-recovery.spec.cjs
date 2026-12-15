'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { staffFixture, id, section, entry, defaults } = require('./support/staff-waitlist-fixture.cjs');
const button = (page, name) => page.getByRole('button', { name, exact: true });
const body = page => page.locator('#drawer-body');
const denied = page => expect(body(page)).toContainText('Private workflow details have been cleared');
const gate = () => { let release, arrive; return { held: new Promise(resolve => { release = resolve; }),
    arrived: new Promise(resolve => { arrive = resolve; }), release: () => release(), arrive: () => arrive() }; };
const paths = { queue: `/sis/sections/${section}/waitlist/`, policy: `/sis/sections/${section}/waitlist/policy/`,
    history: `/sis/sections/${section}/waitlist/bypass/history/` };
async function open(page, kind) {
    if (kind === 'policy') return button(page, 'Waitlist policy').click();
    await button(page, 'Section waitlist').click();
    if (kind === 'history') await button(page, 'Bypass decision history').click();
    if (kind === 'removal') await button(page, 'Review removal').click();
}
async function review(page, kind) {
    if (kind === 'policy') {
        await page.getByLabel('Allow waitlisting for this section', { exact: true }).check();
        await page.getByLabel('Maximum active requests').fill('25');
        await page.getByLabel('Reason for this section policy').fill('  Fictional retained policy evidence.  ');
        await button(page, 'Review waitlist policy').click();
    } else {
        await page.getByLabel('Reason for removing this request').fill('  Fictional retained removal evidence.  ');
        await button(page, 'Review waitlist removal').click();
    }
    await expect(button(page, kind === 'policy' ? 'Confirm waitlist policy' : 'Confirm waitlist change')).toBeEnabled();
}

test('queue read failures retry exact accepted-position pages and previous-page focus stays local', async ({ page }) => {
    const f = await staffFixture(page); await open(page, 'queue');
    let first = true;
    await page.route('**/waitlist/?after=2', route => first ? (first = false, route.fulfill({ status: 409,
        json: { error: 'Fictional restricted read internals.' } })) : route.fallback());
    await button(page, 'Next waitlist page').click();
    await expect(body(page)).toContainText('Retry the same page.');
    await expect(body(page)).not.toContainText('restricted read internals');
    await expect(button(page, 'Review removal')).toHaveCount(0);
    await button(page, 'Retry waitlist page').focus(); await page.keyboard.press('Enter');
    await expect(button(page, 'Previous waitlist page')).toBeVisible();
    await expect(page.getByRole('region', { name: 'Accepted waitlist order' })).toBeFocused();
    await button(page, 'Previous waitlist page').click();
    await expect(button(page, 'Next waitlist page')).toBeVisible();
    expect(f.waitlistPages).toEqual([null, '2', null]); expect(f.errors).toEqual([]);
});

test('policy reload failures retain disabled flags, an empty limit draft and the reason', async ({ page }) => {
    const f = await staffFixture(page); await open(page, 'policy');
    await page.getByLabel('Maximum active requests').fill('');
    await page.getByLabel('Reason for this section policy').fill('Fictional unsubmitted draft.');
    let first = true;
    await page.route('**/waitlist/policy/', route => first ? (first = false, route.fulfill({ status: 409,
        json: { error: 'Fictional private source.' } })) : route.fallback());
    await button(page, 'Reload section policy').click();
    await expect(button(page, 'Retry section policy')).toBeVisible();
    await button(page, 'Retry section policy').click();
    await expect(page.getByLabel('Maximum active requests')).toHaveValue('');
    await expect(page.getByLabel('Allow waitlisting for this section', { exact: true })).not.toBeChecked();
    await expect(page.getByLabel('Reason for this section policy')).toHaveValue('Fictional unsubmitted draft.');
    expect(f.calls.filter(item => item.path.includes('/waitlist/'))).toHaveLength(0); expect(f.errors).toEqual([]);
});

test('history retries exact frozen boundaries and newer pages preserve the original upper position', async ({ page }) => {
    const f = await staffFixture(page); await open(page, 'history');
    await expect(body(page)).toContainText('Fictional restricted priority evidence.');
    let first = true;
    await page.route('**/bypass/history/?before=90&through=100', route => first ? (first = false, route.fulfill({ status: 409,
        json: { error: 'Fictional private history error.' } })) : route.fallback());
    await button(page, 'Older bypass decisions').click(); await expect(button(page, 'Retry bypass history page')).toBeVisible();
    await expect(body(page)).not.toContainText('restricted priority evidence');
    await button(page, 'Retry bypass history page').click(); await expect(button(page, 'Newer bypass decisions')).toBeVisible();
    await button(page, 'Newer bypass decisions').click(); await expect(button(page, 'Older bypass decisions')).toBeVisible();
    expect(f.reads.filter(item => item.path.endsWith('/bypass/history/')).map(item => item.query))
        .toEqual(['', '?before=90&through=100', '?through=100']); expect(f.errors).toEqual([]);
});

for (const kind of ['queue', 'policy', 'history']) for (const status of [401, 403, 404])
    test(`${kind} ${status} clears the current private source`, async ({ page }) => {
        const f = await staffFixture(page);
        if (kind === 'history') { await open(page, kind); await expect(body(page)).toContainText('restricted priority evidence'); }
        await page.route(url => url.pathname === paths[kind], route => route.fulfill({ status, json: { error: 'Fictional private refusal.' } }));
        if (kind === 'history') await button(page, 'Refresh bypass history').click(); else await open(page, kind);
        if (status === 401) await expect(page).toHaveURL(/\/login\//); else await denied(page);
        await expect(page.locator('body')).not.toContainText('Fictional restricted priority evidence.'); expect(f.errors).toEqual([]);
    });

const badSources = {
    queue_section: data => { data.section_id = id(300); }, queue_duplicate: data => { data.items.push({ ...data.items[0] }); },
    queue_page: data => { data.after = 3; }, queue_rank: data => { data.items[0].rank = 2; },
    queue_missing: data => { data.next_after = null; }, queue_skipped: data => { data.active_before_page = 1; },
    history_section: data => { data.section_id = id(5); }, history_page: data => { data.before = 90; },
    queue_cursor: data => { data.next_after = 0; }, queue_count: data => { data.waiting_count = null; },
    policy_flag: data => { data.policy.enabled = 'false'; }, policy_version: data => { data.version = null; },
    history_boundary: data => { data.through = 3000; }, history_position: data => { data.items[0].accepted_position = 101; },
    history_identity: data => { data.items[0].enrollment_id = 'invalid'; },
};
for (const [name, mutate] of Object.entries(badSources)) test(`${name} source fails closed`, async ({ page }) => {
    const kind = name.split('_')[0], f = await staffFixture(page, { result: (data, path) => {
        if (path === paths[kind]) mutate(data); return data;
    } });
    await open(page, kind); await denied(page); expect(f.calls.filter(item => item.path.includes('/waitlist/'))).toHaveLength(0); expect(f.errors).toEqual([]);
});

for (const kind of ['policy', 'removal']) test(`${kind} uncertainty locks original commands and a definite refusal needs fresh comparison`, async ({ page }) => {
    const f = await staffFixture(page); await open(page, kind); await review(page, kind);
    const path = kind === 'policy' ? '**/waitlist/policy/confirm/' : '**/waitlist/confirm/';
    const submissions = []; let status = 503;
    await page.route(path, route => {
        submissions.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        return status ? route.fulfill({ status, json: { error: 'Fictional private confirmation source.' } }) : route.fallback();
    });
    const confirm = kind === 'policy' ? 'Confirm waitlist policy' : 'Confirm waitlist change';
    const revise = kind === 'policy' ? 'Revise policy' : 'Revise reason';
    await button(page, confirm).click(); await expect(button(page, 'Retry original request')).toBeEnabled();
    await expect(button(page, revise)).toBeDisabled();
    await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeVisible();
    await expect(body(page)).not.toContainText('private confirmation source');
    status = 409; await button(page, 'Retry original request').click();
    await expect(button(page, 'Retry original request')).toBeDisabled(); await expect(button(page, revise)).toBeEnabled();
    expect(submissions[0]).toEqual(submissions[1]);
    status = 0; await button(page, kind === 'policy' ? 'Refresh policy review' : 'Refresh removal review').click();
    await expect(button(page, confirm)).toBeEnabled(); await button(page, confirm).click();
    await expect(body(page)).toContainText(kind === 'policy' ? 'original policy decision' : 'original selected request');
    expect(submissions[2].operation_id).not.toBe(submissions[0].operation_id);
    if (kind === 'removal') expect(submissions[2].entry_id).toBe(entry);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
});

for (const kind of ['policy', 'removal']) for (const field of ['operation_id', 'entry_id'])
    test(`${kind} accepted ${field} mismatch cannot claim completion`, async ({ page }) => {
        const f = await staffFixture(page, { result: (data, path) => {
            if (path === (kind === 'policy' ? paths.policy : paths.queue) + 'confirm/') data[field] = id(300);
            return data;
        } });
        await open(page, kind); await review(page, kind);
        await button(page, kind === 'policy' ? 'Confirm waitlist policy' : 'Confirm waitlist change').click();
        await denied(page); expect(f.errors).toEqual([]);
    });

for (const status of [401, 403, 404]) test(`policy confirmation ${status} clears private reviewed settings`, async ({ page }) => {
    const f = await staffFixture(page); await open(page, 'policy'); await review(page, 'policy');
    await page.route('**/waitlist/policy/confirm/', route => route.fulfill({ status, json: { error: 'Fictional private policy failure.' } }));
    await button(page, 'Confirm waitlist policy').click();
    if (status === 401) await expect(page).toHaveURL(/\/login\//); else await denied(page);
    await expect(page.locator('body')).not.toContainText('Fictional retained policy evidence.'); expect(f.errors).toEqual([]);
});

for (const kind of ['policy', 'removal']) test(`${kind} mismatched proposed decision is refused before confirmation`, async ({ page }) => {
    const f = await staffFixture(page, { result: (data, path) => {
        if (path === (kind === 'policy' ? paths.policy : paths.queue) + 'review/') {
            if (kind === 'policy') data.policy.maximum_active = 100; else data.entry_id = id(300);
        }
        return data;
    } });
    await open(page, kind);
    if (kind === 'policy') {
        await page.getByLabel('Maximum active requests').fill('25'); await page.getByLabel('Reason for this section policy').fill('Fictional policy.');
        await button(page, 'Review waitlist policy').click();
    } else {
        await page.getByLabel('Reason for removing this request').fill('Fictional removal.'); await button(page, 'Review waitlist removal').click();
    }
    await denied(page); expect(f.calls.filter(item => item.path.endsWith('/confirm/'))).toHaveLength(0); expect(f.errors).toEqual([]);
});

for (const kind of ['policy', 'removal']) test(`${kind} retired review actions cannot replace a newer comparison when reattached`, async ({ page }) => {
    const f = await staffFixture(page); await open(page, kind); await review(page, kind);
    await page.evaluate(() => { window.retiredReviewActions = [...document.querySelectorAll('#drawer-body button')]; });
    await button(page, kind === 'policy' ? 'Revise policy' : 'Revise reason').click();
    await page.getByLabel(kind === 'policy' ? 'Reason for this section policy' : 'Reason for removing this request').fill('Fictional newer reviewed reason.');
    await button(page, kind === 'policy' ? 'Review waitlist policy' : 'Review waitlist removal').click();
    const confirm = page.locator('.registration-change').getByRole('button', { name: kind === 'policy' ? 'Confirm waitlist policy' : 'Confirm waitlist change', exact: true });
    await expect(confirm).toBeEnabled(); const before = f.reads.filter(item => item.path.includes('/waitlist/')).length;
    await page.evaluate(() => {
        const bin = document.createElement('aside'); bin.setAttribute('aria-label', 'Fictional retired controls'); document.body.append(bin);
        for (const control of window.retiredReviewActions) { bin.append(control); control.disabled = false; control.click(); }
    });
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(body(page)).toContainText('Fictional newer reviewed reason.'); await expect(confirm).toBeEnabled();
    expect(f.reads.filter(item => item.path.includes('/waitlist/')).length).toBe(before); expect(f.errors).toEqual([]);
});

for (const status of [200, 403]) test(`an older policy-context ${status} cannot start a review after a new draft owns the task`, async ({ page }) => {
    const f = await staffFixture(page); await open(page, 'policy');
    await expect(page.getByLabel('Reason for this section policy')).toBeVisible();
    const held = gate(); let count = 0;
    await page.route('**/waitlist/policy/', async route => {
        if (++count !== 1) return route.fallback();
        const response = status === 200 ? await route.fetch() : null;
        held.arrive(); await held.held;
        return response ? route.fulfill({ response }) : route.fulfill({ status: 403, json: { error: 'Fictional older refusal.' } });
    });
    await page.getByLabel('Reason for this section policy').fill('Fictional older reason.'); await button(page, 'Review waitlist policy').click();
    await held.arrived; await button(page, 'Revise policy').click();
    await page.getByLabel('Reason for this section policy').fill('Fictional newer reason.'); await button(page, 'Review waitlist policy').click();
    await expect(button(page, 'Confirm waitlist policy')).toBeEnabled();
    const returned = page.waitForResponse(response => new URL(response.url()).pathname === paths.policy);
    held.release(); await returned;
    await expect(body(page)).toContainText('Fictional newer reason.');
    expect(f.calls.filter(item => item.path.endsWith('/policy/review/')).map(item => item.data.reason)).toEqual(['Fictional newer reason.']);
    expect(f.errors).toEqual([]);
});

for (const kind of ['queue', 'history']) test(`${kind} paging stops at fifty manual pages and refresh starts again`, async ({ page }) => {
    const f = await staffFixture(page); let reads = 0;
    await page.route(url => url.pathname === paths[kind], route => {
        const query = new URL(route.request().url()).searchParams;
        reads++;
        if (kind === 'queue') {
            const position = Number(query.get('after') || 0) + 1;
            return route.fulfill({ json: { section_id: section, section_code: 'HIST 101.A', policy: defaults(), waiting_count: 100,
                after: position - 1, active_before_page: position - 1, seats_remaining: 0, next_after: position, items: [{ entry_id: id(position + 100), student_id: id(position + 300),
                    current_name: 'Fictional bounded request', current_institutional_id: 'FICTIONAL', accepted_position: position, rank: position }] } });
        }
        const position = Number(query.get('before') || 1601) - 1;
        return route.fulfill({ json: { section_id: section, before: Number(query.get('before')) || null,
            section_code: 'HIST 101.A', through: 1800, next_before: position,
            items: [{ operation_id: id(position + 100), entry_id: entry, student_id: id(2), actor_id: id(30), enrollment_id: id(99),
                current_name: 'Fictional bounded history', current_institutional_id: 'FICTIONAL', reason: 'Fictional reason',
                effective_at: '2026-12-06T12:00:00Z', earlier_requests: 1, accepted_position: position }] } });
    });
    await open(page, kind); const next = kind === 'queue' ? 'Next waitlist page' : 'Older bypass decisions';
    for (let pageNumber = 1; pageNumber < 50; pageNumber++) await button(page, next).click();
    await expect(body(page)).toContainText('page limit was reached'); await expect(button(page, next)).toHaveCount(0);
    await button(page, kind === 'queue' ? 'Refresh waitlist' : 'Refresh bypass history').click();
    await expect(button(page, next)).toBeVisible(); expect(reads).toBe(51); expect(f.errors).toEqual([]);
});

for (const [kind, lifecycle] of [['queue', 'hidden'], ['history', 'pagehide'], ['policy', 'detached'], ['removal', 'pagehide']])
    test(`${kind} ${lifecycle} suppresses pending private results and retained controls`, async ({ page }) => {
        const f = await staffFixture(page), held = gate();
        if (kind === 'policy' || kind === 'removal') { await open(page, kind); await review(page, kind); }
        const path = kind === 'policy' ? paths.policy + 'confirm/' : kind === 'removal' ? paths.queue + 'confirm/' : paths[kind];
        await page.route(url => url.pathname === path, async route => { held.arrive(); await held.held; return route.fallback(); });
        if (kind === 'queue' || kind === 'history') await open(page, kind);
        else await button(page, kind === 'policy' ? 'Confirm waitlist policy' : 'Confirm waitlist change').click();
        await held.arrived;
        await page.evaluate(mode => {
            const root = document.querySelector('.registration-change');
            window.retiredWaitlist = { root, controls: [...root.querySelectorAll('button')] };
            if (mode === 'hidden') root.hidden = true; else if (mode === 'detached') root.remove();
            else window.dispatchEvent(new PageTransitionEvent('pagehide'));
        }, lifecycle);
        const returned = page.waitForResponse(response => new URL(response.url()).pathname === path); held.release(); await returned;
        const calls = f.reads.filter(item => item.path.includes('/waitlist/')).length;
        await page.evaluate(() => {
            const { root, controls } = window.retiredWaitlist; root.hidden = false; document.querySelector('#drawer-body').append(root);
            for (const control of controls) { root.append(control); control.disabled = false; control.click(); }
        });
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        expect(f.reads.filter(item => item.path.includes('/waitlist/')).length).toBe(calls); expect(f.errors).toEqual([]);
    });

for (const kind of ['policy', 'removal']) test(`${kind} keyboard original recovery reflows with measured doubled text at 320 pixels`, async ({ page }) => {
    const f = await staffFixture(page); await open(page, kind); await review(page, kind);
    const path = kind === 'policy' ? paths.policy + 'confirm/' : paths.queue + 'confirm/'; let first = true;
    await page.route(url => url.pathname === path, route => first ? (first = false, route.fulfill({ status: 503, json: { error: 'Fictional interrupted confirmation.' } })) : route.fallback());
    await button(page, kind === 'policy' ? 'Confirm waitlist policy' : 'Confirm waitlist change').click();
    const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
    const before = await retry.evaluate(element => parseFloat(getComputedStyle(element).fontSize));
    await page.setViewportSize({ width: 320, height: 900 });
    await page.evaluate(() => { const root = document.documentElement; root.style.setProperty('font-size', `${parseFloat(getComputedStyle(root).fontSize) * 2}px`, 'important'); });
    await expect.poll(() => retry.evaluate(element => parseFloat(getComputedStyle(element).fontSize))).toBeGreaterThanOrEqual(before * 1.99);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await retry.scrollIntoViewIfNeeded(); if (kind === 'removal') await page.screenshot({ path: 'test-results/staff-waitlist-removal-320-double.png' });
    await retry.focus(); await page.keyboard.press('Enter');
    await expect(body(page)).toContainText(kind === 'policy' ? 'original policy decision' : 'original selected request'); expect(f.errors).toEqual([]);
});

test('the saved policy finder works after a failed current read and preserves the unsubmitted draft', async ({ page }) => {
    const f = await staffFixture(page);
    await open(page, 'policy');
    await page.getByLabel('Maximum active requests').fill('');
    await page.getByLabel('Reason for this section policy').fill('Fictional unsubmitted draft.');
    await page.route('**/waitlist/policy/', route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    await button(page, 'Reload section policy').click();
    await expect(button(page, 'Retry section policy')).toBeVisible();
    await button(page, 'Find a saved waitlist policy decision').press('Enter');
    const field = page.getByLabel('Waitlist policy decision reference', { exact: true });
    await expect(field).toBeFocused();
    await page.setViewportSize({ width: 320, height: 812 });
    expect((await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    let reads = 0;
    await page.route('**/policy/receipts/*/', route => ++reads === 1 ? route.fulfill({ status: 404, json: {} })
        : route.fulfill({ json: { status: 'recorded', action: 'policy', entry_id: null, operation_id: id(88),
            section_id: section, accepted_position: 3, policy: { ...defaults(), maximum_active: 25 },
            recorded_at: '2026-08-10T17:00:00Z' } }));
    await field.fill(id(88));
    await button(page, 'Check saved waitlist policy').press('Enter');
    await expect(body(page)).toContainText('No saved waitlist policy matches that reference.');
    await expect(field).toHaveValue(id(88));
    await button(page, 'Check saved waitlist policy').press('Enter');
    await expect(page.getByRole('region', { name: 'Original waitlist policy decision' })).toContainText('25');
    await button(page, 'View policy').click();
    await expect(page.getByLabel('Maximum active requests')).toHaveValue('');
    await expect(page.getByLabel('Reason for this section policy')).toHaveValue('Fictional unsubmitted draft.');
    expect(f.calls.filter(call => call.path.includes('/waitlist/policy/'))).toHaveLength(0);
    expect(f.errors).toEqual([]);
});

test('a policy receipt with different original settings cannot resolve a pending confirmation', async ({ page }) => {
    const f = await staffFixture(page);
    await open(page, 'policy');
    await review(page, 'policy');
    let operation;
    await page.route('**/waitlist/policy/confirm/', route => {
        operation = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')).operation_id;
        return route.fulfill({ status: 503, json: {} });
    });
    await button(page, 'Confirm waitlist policy').click();
    await expect(button(page, 'Check saved waitlist policy')).toBeEnabled();
    await page.route('**/policy/receipts/*/', route => route.fulfill({ json: {
        status: 'recorded', action: 'policy', entry_id: null, operation_id: operation, section_id: section,
        accepted_position: 1, policy: { ...defaults(), enabled: true, maximum_active: 90 },
        recorded_at: '2026-08-10T17:00:00Z',
    } }));
    await button(page, 'Check saved waitlist policy').press('Enter');
    await denied(page);
    await expect(page.getByRole('region', { name: 'Original waitlist policy decision' })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

test('a full queue keeps accepted positions when earlier requests leave during a failed last-page read', async ({ page }) => {
    const f = await staffFixture(page);
    let removed = 0;
    const cursors = [];
    await page.route(url => url.pathname === paths.queue, route => {
        const after = Number(new URL(route.request().url()).searchParams.get('after'));
        cursors.push(after);
        if (after === 81 && !removed) {
            removed = 3;
            return route.fulfill({ status: 503, json: {} });
        }
        const start = Math.max(removed, after - 1);
        const items = Array.from({ length: Math.min(20, 100 - start) }, (_, i) => {
            const index = start + i;
            return { entry_id: id(100 + index), student_id: id(300 + index), current_name: 'Fictional student ' + index,
                current_institutional_id: 'F-' + index, accepted_position: index + 2, rank: index + 1 - removed };
        });
        return route.fulfill({ json: { section_id: section, section_code: 'HIST 101.A',
            policy: { ...defaults(), maximum_active: 100 }, waiting_count: 100 - removed, seats_remaining: 1,
            after, active_before_page: start - removed, items, next_after: start < 80 ? items.at(-1).accepted_position : null } });
    });
    await open(page, 'queue');
    for (let i = 0; i < 4; i++) await button(page, 'Next waitlist page').click();
    await button(page, 'Retry waitlist page').press('Enter');
    const last = body(page).getByRole('row').filter({ hasText: 'Fictional student 99' });
    await expect(last.getByRole('cell', { name: '97', exact: true })).toBeVisible();
    await expect(button(page, 'Next waitlist page')).toHaveCount(0);
    expect(cursors).toEqual([0, 21, 41, 61, 81, 81]);
    expect(f.errors).toEqual([]);
});
