const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/student-degree-fixture.cjs');
const { recordedFixture } = require('./support/recorded-progress-fixture.cjs');
const studio = page => page.locator('dialog.degree-audit-studio');
async function setup(page, mode) {
    const f = await fixture(page, { assigned: true, activeWaiver: mode === 'revoke' });
    const state = { calls: [], commitFailure: null, readFailure: null, reviewFailure: null,
        reviewGate: null, commitGate: null, afterCommit: false };
    const record = mode === 'record';
    if (record) await recordedFixture(page, '**/degree-requirements/records/**', { canRecord: true, empty: true });
    const base = record ? f.base + 'records/' : f.adjustmentBase;
    const read = path => record ? path.startsWith(base) && !path.endsWith('/page/') && !path.endsWith('/review/') && !path.endsWith('/confirm/') : path === base;
    await page.route('**/sis/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : null;
        if (!path.startsWith(base)) return route.fallback();
        state.calls.push({ path, data });
        let failure;
        if (path.endsWith(record ? '/confirm/' : '/commit/')) {
            if (state.commitGate) await state.commitGate;
            state.afterCommit = true; failure = state.commitFailure;
        } else if (path.endsWith('/review/') || path.endsWith('/revoke-review/')) {
            if (state.reviewGate) await state.reviewGate;
            failure = state.reviewFailure;
        } else if (read(path)) failure = state.readFailure;
        if (failure) return route.fulfill({ status: failure, json: { error: 'Fictional unavailable private source.' } });
        await route.fallback();
    });
    if (record) {
        await studio(page).getByRole('button', { name: 'Recorded progress reviews', exact: true }).click();
        await studio(page).getByRole('button', { name: 'Record a new progress review', exact: true }).click();
    } else {
        await studio(page).getByRole('button', { name: 'Student exceptions', exact: true }).click();
        if (mode === 'revoke') await studio(page).getByRole('button', { name: 'Review revocation', exact: true }).click();
        else {
            await studio(page).getByRole('button', { name: 'Approve an exception', exact: true }).click();
            if (mode === 'minimum') {
                await studio(page).getByRole('button', { name: 'Requirement minimum', exact: true }).click();
                await studio(page).getByRole('button', { name: /Degree.*Required credits · 120$/ }).click();
                await studio(page).getByLabel('New required minimum', { exact: true }).fill('108');
            } else await studio(page).getByRole('button', { name: 'MATH.101 · Algebra', exact: true }).click();
        }
    }
    state.reason = record ? 'Reason for recording this review' : mode === 'revoke' ? 'Reason for revocation' : 'Reason for student exception';
    state.review = record ? 'Review progress to record' : mode === 'revoke' ? 'Prepare revocation' : 'Review exception';
    state.confirm = record ? 'Confirm recorded progress' : mode === 'revoke' ? 'Revoke reviewed exception' : 'Approve reviewed exception';
    state.revise = record ? 'Revise recorded review' : 'Change review';
    state.commit = base + (record ? 'confirm/' : 'commit/');
    state.base = base; state.record = record; state.f = f;
    await studio(page).getByLabel(state.reason, { exact: true }).fill('Fictional private retained exception draft.');
    return state;
}
async function review(page, state) {
    await studio(page).getByRole('button', { name: state.review, exact: true }).click();
    await expect(studio(page).getByRole('button', { name: state.confirm, exact: true })).toBeVisible();
}
for (const target of ['', 'preview/', 'routing/']) {
    test(`a mismatched ${target || 'exceptions/'} response clears the selected pursuit`, async ({ page }) => {
        const f = await fixture(page, { assigned: true, activeWaiver: true });
        await page.route('**' + f.adjustmentBase + target, route => route.fulfill({ json: {
            student_id: '00000000000000000000000001', assignment_id: '00000000000000000000000099', specialization_id: null,
        } }));
        await studio(page).getByRole('button', { name: 'Student exceptions', exact: true }).click();
        if (target) await studio(page).getByRole('button', {
            name: target === 'preview/' ? 'Preview requirements with approvals' : 'Course routing', exact: true,
        }).click();
        await expect(studio(page).locator('.report-workbench-body').getByRole('alert')).toContainText('Private workflow details have been cleared');
        await expect(studio(page).getByRole('button', { name: 'Approve an exception', exact: true })).toHaveCount(0);
        expect(f.errors).toEqual([]);
    });
}

test('degree exception history retries the exact page and rejects a substituted cursor', async ({ page }) => {
    const f = await fixture(page, { assigned: true });
    const requests = [];
    await page.route('**' + f.adjustmentBase + 'history/', route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        requests.push(data);
        if (requests.length === 2) return route.fulfill({ status: 503, json: {} });
        return route.fulfill({ json: { student_id: '00000000000000000000000001',
            assignment_id: '00000000000000000000000002', specialization_id: null,
            cursor: data.cursor ? 'incorrect-page' : null, items: [], next_cursor: data.cursor ? null : 'next-page' } });
    });
    await studio(page).getByRole('button', { name: 'Student exceptions', exact: true }).click();
    await studio(page).getByRole('button', { name: 'Exception history', exact: true }).click();
    await studio(page).getByRole('button', { name: 'Next page', exact: true }).click();
    await studio(page).getByRole('button', { name: 'Retry exception history', exact: true }).press('Enter');
    await expect(studio(page).locator('.report-workbench-body').getByRole('alert')).toContainText('Private workflow details have been cleared');
    expect(requests).toEqual([{}, { cursor: 'next-page' }, { cursor: 'next-page' }]);
    expect(f.errors).toEqual([]);
});
for (const mode of ['waiver', 'minimum', 'revoke', 'record']) {
    for (const accepted of [false, true]) test(`${mode} recovers the original ${accepted ? 'accepted command after a current-read conflict' : 'uncertain command'} with protected close and keyboard retry`, async ({ page }) => {
        const s = await setup(page, mode); await review(page, s);
        if (accepted) s.readFailure = 409; else s.commitFailure = 503;
        await studio(page).getByRole('button', { name: s.confirm, exact: true }).click();
        const retry = studio(page).getByRole('button', { name: 'Retry original request', exact: true });
        await expect(retry).toBeEnabled(); await expect(studio(page).getByRole('button', { name: s.revise, exact: true })).toBeDisabled();
        await page.keyboard.press('Escape'); await expect(studio(page)).toBeVisible();
        await studio(page).getByRole('button', { name: 'Close builder', exact: true }).click(); await expect(studio(page)).toBeVisible();
        await page.setViewportSize({ width: 320, height: 950 }); await page.addStyleTag({ content: 'html { font-size: 200%; }' });
        const close = studio(page).getByRole('button', { name: 'Close builder', exact: true });
        await close.scrollIntoViewIfNeeded();
        const bounds = await close.boundingBox();
        expect(bounds.x).toBeGreaterThanOrEqual(0); expect(bounds.x + bounds.width).toBeLessThanOrEqual(320);
        expect(await studio(page).evaluate(dialog => dialog.scrollWidth <= dialog.clientWidth + 1)).toBe(true);
        expect((await new AxeBuilder({ page }).include('dialog.degree-audit-studio').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        if (mode === 'minimum' && accepted) {
            await retry.scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-degree-exception-recovery-phone.png' });
        }
        s.readFailure = null; s.commitFailure = null;
        await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
        const commits = s.calls.filter(c => c.path === s.commit); expect(commits).toHaveLength(2);
        expect(commits[1].data).toEqual(commits[0].data); expect(s.f.errors).toEqual([]);
    });
    test(`${mode} preserves the rejected draft through a failed explicit fresh review`, async ({ page }) => {
        const s = await setup(page, mode); await review(page, s); s.commitFailure = 409;
        await studio(page).getByRole('button', { name: s.confirm, exact: true }).click();
        await expect(studio(page).getByRole('button', { name: s.confirm, exact: true })).toBeDisabled();
        s.readFailure = 503; s.reviewFailure = s.record ? 503 : null;
        await studio(page).getByRole('button', { name: s.revise, exact: true }).click();
        if (s.record) await studio(page).getByRole('button', { name: s.review, exact: true }).click();
        if (!s.record) await expect(studio(page)).toContainText('Fictional private retained exception draft.');
        if (!s.record) {
            await expect(studio(page).getByRole('button', { name: s.confirm, exact: true })).toBeDisabled();
            s.readFailure = null;
            await studio(page).getByRole('button', { name: s.revise, exact: true }).click();
        }
        await expect(studio(page).getByLabel(s.reason, { exact: true })).toHaveValue('Fictional private retained exception draft.');
        if (mode === 'minimum') await expect(studio(page).getByLabel('New required minimum', { exact: true })).toHaveValue('108');
    });
    test(`${mode} clears private comparisons and drafts after a denied current read`, async ({ page }) => {
        const s = await setup(page, mode); await review(page, s); s.readFailure = 403;
        await studio(page).getByRole('button', { name: s.confirm, exact: true }).click();
        await expect(studio(page)).toContainText('Private workflow details have been cleared');
        await expect(studio(page)).not.toContainText('Fictional private retained');
        await expect(studio(page).getByRole('button', { name: s.confirm, exact: true })).toHaveCount(0);
    });
    for (const stage of ['review', 'commit']) test(`${mode} ignores a delayed ${stage} after task replacement`, async ({ page }) => {
        const s = await setup(page, mode); let release;
        const gate = new Promise(resolve => { release = resolve; });
        if (stage === 'commit') { await review(page, s); s.commitGate = gate; }
        else s.reviewGate = gate;
        const path = stage === 'commit' ? s.commit : s.base + (mode === 'revoke' ? 'revoke-review/' : 'review/');
        await studio(page).getByRole('button', { name: stage === 'commit' ? s.confirm : s.review, exact: true }).click();
        await expect.poll(() => s.calls.some(c => c.path === path)).toBe(true);
        await studio(page).evaluate(dialog => dialog.remove());
        const finished = page.waitForResponse(r => new URL(r.url()).pathname === path); release(); await finished;
        await page.waitForLoadState('networkidle'); await expect(studio(page)).toHaveCount(0);
        expect(s.calls.filter(c => c.path !== path && c.path.startsWith(s.base) && !c.path.endsWith('/review/') && !c.path.endsWith('/revoke-review/')).length).toBeLessThanOrEqual(1);
        expect(s.f.errors).toEqual([]);
    });
}

for (const field of ['student_id', 'assignment_id', 'operation_id', 'kind', 'adjustment_id', 'action']) {
    test(`an uncertain waiver cannot be settled with a different ${field}`, async ({ page }) => {
        const state = await setup(page, 'waiver');
        await review(page, state);
        const operation = await studio(page).getByText('Exception decision reference', { exact: false })
            .locator('code').textContent();
        state.commitFailure = 503;
        await studio(page).getByRole('button', { name: state.confirm, exact: true }).click();
        const receipt = {
            student_id: state.base.split('/')[3], assignment_id: state.base.split('/')[5], specialization_id: null,
            operation_id: operation, adjustment_id: operation, kind: 'waiver', action: 'grant', active: true,
            recorded_at: '2026-08-01T11:00:00Z', effective_at: '2026-08-01T10:00:00Z', version: 1,
        };
        await page.route('**/degree-adjustments/receipt/', async route => {
            const request = route.request();
            expect(request.method()).toBe('POST');
            expect(request.headers()['x-csrf-token']).toBeTruthy();
            expect(JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')))
                .toEqual({ operation_id: operation });
            const replacement = field === 'kind' ? 'minimum' : field === 'action' ? 'revoke' : '7'.repeat(26);
            await route.fulfill({ json: { receipt: { ...receipt, [field]: replacement } } });
        });
        await studio(page).getByRole('button', { name: 'Check saved exception decision', exact: true }).click();
        if (['student_id', 'assignment_id'].includes(field)) {
            await expect(studio(page)).toContainText('Private workflow details have been cleared');
            await expect(studio(page)).not.toContainText(operation);
            await expect(studio(page)).not.toContainText('Fictional private retained exception draft.');
        } else {
            await expect(studio(page)).toContainText('No matching receipt could be verified');
            await expect(studio(page).getByRole('button', { name: 'Retry original request' })).toBeEnabled();
        }
        expect(state.calls.filter(call => call.path === state.commit)).toHaveLength(1);
        expect(state.f.errors).toEqual([]);
    });
}
