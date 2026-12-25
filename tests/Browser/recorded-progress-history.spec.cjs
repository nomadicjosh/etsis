'use strict';
const { test, expect } = require('@playwright/test');
const { fixture, accessible } = require('./support/student-degree-fixture.cjs');
const { recordedFixture } = require('./support/recorded-progress-fixture.cjs');
const id = n => String(n).padStart(26, '0');
const sampleReport = require('./support/degree-audit-report-sample.cjs');

async function setup(page, options = {}) {
    const source = await fixture(page, { assigned: true, readOnly: options.readOnly });
    const records = await recordedFixture(page, '**/degree-requirements/records/**',
        options.explanations ? { explanations: options.explanations } : {});
    let denied = false, receipts = [];
    const calls = [];
    await page.route('**/sis/history-checks/progress/**', async route => {
        const req = route.request();
        const path = new URL(req.url()).pathname;
        const data = JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json'));
        expect(req.headers()['x-csrf-token']).toBeTruthy();
        calls.push({ path, data });
        if (denied) return route.fulfill({ status: 403, json: { error: 'Current progress support duty is required.' } });
        if (path.endsWith('/run/')) {
            if (options.delay) await options.delay();
            const receipt = { reference: id(80), status: 'verified', events_checked: 1, checked_at: '2026-08-10T12:00:00Z' };
            receipts = [receipt];
            return route.fulfill({ json: { result: { status: 'verified', scope: 'recorded_degree_progress',
                progress_record_reference: id(60), events_checked: 1, position: 1, records_checked: 1, issues: [], records_changed: false },
                receipt, event_limit: 200 } });
        }
        return route.fulfill({ json: { items: receipts, next_after: null } });
    });
    await page.getByRole('button', { name: 'Recorded progress reviews', exact: true }).click();
    await page.getByRole('button', { name: /^Open review/ }).click();
    await expect(page.getByText('Remaining earned credits needed for this minimum: 114.', { exact: true })).toBeVisible();
    return { ...source, records, checks: calls, deny: () => { denied = true; } };
}

test('a saved progress check returns to the exact selected review with a fresh private read', async ({ page }) => {
    const f = await setup(page);
    await page.getByRole('button', { name: 'Check recorded progress history', exact: true }).click();
    await expect(page.locator('dialog.degree-audit-studio')).toHaveCount(0);
    const body = page.locator('#drawer-body');
    await expect(body).toContainText('does not recalculate progress');
    expect(f.checks.filter(call => call.path.endsWith('/run/'))).toHaveLength(0);
    await page.getByRole('button', { name: 'Run history check', exact: true }).click();
    await expect(body).toContainText('Recorded progress observations checked: 1');
    await expect(body).toContainText('restricted support receipt was recorded');
    await page.screenshot({ path: '/tmp/etsis-recorded-progress-history-desktop.png' });
    await page.setViewportSize({ width: 320, height: 1000 });
    const rootSize = await page.evaluate(() => parseFloat(getComputedStyle(document.documentElement).fontSize));
    await page.route('**/fixtures/progress-check-enlarged.css', route => route.fulfill({ contentType: 'text/css',
        body: `html { font-size: ${rootSize * 2}px !important; }` }));
    await page.evaluate(() => {
        const link = document.createElement('link');
        link.rel = 'stylesheet'; link.href = '/fixtures/progress-check-enlarged.css';
        document.head.append(link);
    });
    await expect.poll(() => page.evaluate(() => parseFloat(getComputedStyle(document.documentElement).fontSize)))
        .toBe(rootSize * 2);
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.screenshot({ path: '/tmp/etsis-recorded-progress-history.png', fullPage: true });
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    const summary = page.getByRole('region', { name: 'Recorded progress summary' });
    await expect(summary).toContainText('Computing <b>fictional</b>');
    await expect(summary.getByRole('heading', { name: 'Recorded progress summary', exact: true })).toBeFocused();
    // A saved review keeps its frozen result; course explanations are never recomputed for it.
    await expect(summary.locator('[data-explanations-not-recorded]'))
        .toHaveText(/^Explanations were not recorded for this saved review\./);
    expect(f.records.calls.filter(call => call.path.endsWith(`/${id(60)}/`))).toHaveLength(2);
    expect(f.calls.filter(call => call.path.endsWith('/progress/'))).toHaveLength(0);
    expect(f.errors).toEqual([]);
});

test('returning before a delayed check cannot replace the selected saved summary', async ({ page }) => {
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    const f = await setup(page, { delay: () => gate });
    await page.getByRole('button', { name: 'Check recorded progress history', exact: true }).click();
    await page.getByRole('button', { name: 'Run history check', exact: true }).click();
    await expect.poll(() => f.checks.filter(call => call.path.endsWith('/run/')).length).toBe(1);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    release();
    await expect(page.getByRole('region', { name: 'Recorded progress summary' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Run history check', exact: true })).toBeHidden();
    expect(f.errors).toEqual([]);
});

test('lost support authority clears a previous saved-progress verification result', async ({ page }) => {
    const f = await setup(page);
    await page.getByRole('button', { name: 'Check recorded progress history', exact: true }).click();
    await page.getByRole('button', { name: 'Run history check', exact: true }).click();
    const body = page.locator('#drawer-body');
    await expect(body).toContainText('Recorded progress observations checked: 1');
    f.deny();
    await page.getByRole('button', { name: 'Refresh previous checks', exact: true }).click();
    await expect(body).toContainText('Private workflow details have been cleared');
    await expect(body).not.toContainText('Recorded progress observations checked: 1');
    await expect(body).not.toContainText(`Support reference: ${id(80)}`);
    expect(f.errors).toEqual([]);
});

test('student-read authority alone never exposes recorded-progress support actions', async ({ page }) => {
    const f = await setup(page, { readOnly: true });
    await expect(page.getByRole('region', { name: 'Recorded progress summary' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Check recorded progress history', exact: true })).toHaveCount(0);
    expect(f.checks).toEqual([]);
    expect(f.errors).toEqual([]);
});

test('returning to a saved review rechecks access before showing its private summary', async ({ page }) => {
    const f = await setup(page);
    await page.getByRole('button', { name: 'Check recorded progress history', exact: true }).click();
    await page.route(`**/degree-requirements/records/${id(60)}/`, route =>
        route.fulfill({ status: 403, json: { error: 'Saved progress access is no longer available.' } }));
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.locator('dialog.degree-audit-studio').getByRole('alert'))
        .toContainText('These recorded progress details are not available to you.');
    await expect(page.locator('dialog.degree-audit-studio').getByRole('alert')).toBeFocused();
    await expect(page.locator('dialog.degree-audit-studio')).not.toContainText('Saved progress access is no longer available.');
    await expect(page.getByRole('region', { name: 'Recorded progress summary' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Check recorded progress history', exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

/** The sample audit as a saved review keeps it: in-progress registrations counted, not listed. */
function savedReport() {
    const report = structuredClone(sampleReport);
    for (const group of report.groups) {
        const listed = group.rows.filter(row => row.status !== 'in_progress');
        if (listed.length !== group.rows.length) group.in_progress_not_listed = group.rows.length - listed.length;
        group.rows = listed;
    }
    return report;
}

test('a saved review shows the audit explanations frozen with it, without listing in-progress courses', async ({ page }) => {
    const report = savedReport();
    const f = await setup(page, { explanations: { status: 'recorded', components: [{ label: 'Degree', report }] } });
    const summary = page.getByRole('region', { name: 'Recorded progress summary' });
    await expect(summary.locator('[data-explanations-not-recorded]')).toHaveCount(0);
    const audit = summary.locator('[data-degree-audit-report]');
    await expect(audit).toHaveCount(1);
    await expect(audit.locator('.degree-audit-eyebrow')).toHaveText('Saved review · as it was then');
    await expect(audit).toContainText('As of 2026-08-10');
    await expect(audit.locator('[data-degree-audit-saved]')).toContainText('later grades, courses and catalog changes do not change them');
    await expect(audit.getByRole('button', { name: 'Print', exact: true })).toBeVisible();
    await expect(audit.locator('[data-degree-audit-pdf]')).toHaveCount(0);
    await expect(audit.locator('[data-degree-audit-row="in_progress"]')).toHaveCount(0);
    const counted = report.groups.filter(group => group.in_progress_not_listed > 0).length;
    expect(counted).toBeGreaterThan(0);
    await expect(audit.locator('[data-degree-audit-in-progress-not-listed]')).toHaveCount(counted);
    await expect(audit.locator('[data-degree-audit-explanation]').first()).toBeVisible();
    await expect(audit.locator('b')).toHaveCount(0);
    await accessible(page);
    await page.setViewportSize({ width: 320, height: 900 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test('a saved review too large to keep its audit says so instead of showing another one', async ({ page }) => {
    const f = await setup(page, { explanations: { status: 'omitted_size' } });
    const summary = page.getByRole('region', { name: 'Recorded progress summary' });
    await expect(summary.locator('[data-explanations-omitted]')).toContainText('too large');
    await expect(summary.locator('[data-degree-audit-report]')).toHaveCount(0);
    await expect(summary.locator('[data-explanations-not-recorded]')).toHaveCount(0);
    expect(f.errors).toEqual([]);
});
