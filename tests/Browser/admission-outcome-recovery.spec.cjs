const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
const modes = [
    { name: 'acceptance', initial: 'submitted', target: 'accepted', confirm: 'Confirm acceptance', conflict: 409 },
    { name: 'rejection', initial: 'submitted', target: 'rejected', confirm: 'Confirm rejection', conflict: 410 },
    { name: 'corrected acceptance', initial: 'rejected', target: 'accepted', confirm: 'Confirm admissions correction', correction: true, conflict: 422 },
    { name: 'corrected rejection', initial: 'accepted', target: 'rejected', confirm: 'Confirm admissions correction', correction: true, conflict: 400 },
];
const reason = mode => mode.correction ? 'Reason for admissions correction' : 'Reason for admissions decision';
const revise = mode => mode.correction ? 'Revise admissions correction' : 'Revise admissions decision';
const reviewLabel = mode => mode.correction ? 'Review admissions correction' : 'Review admissions decision';
async function fixture(page, mode, options = {}) {
    let status = mode.initial, commits = 0, reviews = 0, failedRead = false, release;
    const held = new Promise(resolve => { release = resolve; });
    const posted = [], reads = [], errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname, raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        if (data) posted.push({ path, data }); else reads.push(path);
        let json = {};
        if (path === '/sis/ui/metrics/') json = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/')) json = { items: path.includes('/applications/')
            ? [{ id: id(1), given_name: 'Fictional', family_name: 'Applicant', status }] : [], next_after: null };
        else if (path === `/sis/applications/${id(1)}/review/`) {
            if (commits && options.delay === 'read') await held;
            if (commits && options.readFailure && !failedRead) {
                failedRead = true; return route.fulfill({ status: options.readFailure, json: { message: 'Fictional current-read failure.' } });
            }
            json = { application: { id: { value: id(1) }, status },
                person: { id: { value: id(2) }, givenName: 'Fictional', familyName: 'Applicant', institutionalId: { value: 'F-123' } },
                labels: { program_code: 'FICT', program_title: 'Fictional program', term_code: '26/FA' } };
        } else if (path.endsWith('/documents/')) json = { application_id: id(1), channel: 'staff', items: [{ id: id(9), name: 'Fictional evidence.pdf', version: 3, can_select_evidence: true, can_download: true }] };
        else if (path.includes('/decision/') && path.endsWith('/review/')) {
            if (options.delay === 'review') await held;
            if (options.denyReview) return route.fulfill({ status: 403, json: { message: 'Fictional review denial.' } });
            json = { application_id: id(1), person_id: options.damage === 'person' ? id(4) : id(2),
                decision_id: id(20 + ++reviews), version: 0, status: mode.target,
                before: { status: mode.initial, history_recorded: true },
                source: { program_code: 'FICT', program_title: 'Fictional program', entry_term_code: '26/FA', submission: null },
                person: { given_name: 'Fictional', family_name: 'Applicant', institutional_id: 'F-123' },
                checklist: { required: true, ready: true, needed: 1, complete: 1, not_needed: 0, pending: [] },
                evidence: data.documents.map(item => ({ ...item,
                    version: options.damage === 'evidence' ? item.version + 1 : item.version, name: 'Fictional evidence.pdf' })),
                effective_on: '2026-08-10', review_token: `fictional-outcome-${reviews}` };
        } else if (path.includes('/decision/') && path.endsWith('/commit/')) {
            commits++;
            if (commits === 1 && options.commitFailure) return route.fulfill({ status: options.commitFailure, json: { message: 'Fictional confirmation failure.' } });
            status = mode.target;
            if (options.delay === 'commit') await held;
            json = { application_id: id(1), decision_id: options.damage === 'receipt' ? id(4) : id(20 + reviews), version: 1, status };
        }
        await route.fulfill({ json, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/'); await page.locator('.workspace-nav-link[data-workspace="applications"]').click();
    await page.getByRole('button', { name: 'Fictional Applicant', exact: true }).click();
    if (mode.correction) await recordAction(page, 'Correct admissions decision');
    else await page.getByRole('button', { name: mode.target === 'accepted' ? 'Accept application' : 'Reject application', exact: true }).click();
    await page.getByLabel(reason(mode)).fill('Fictional protected reason and evidence review.');
    await page.getByRole('button', { name: 'Choose evidence', exact: true }).click();
    await page.getByLabel('Fictional evidence.pdf', { exact: true }).check();
    return { posted, reads, errors, release };
}
const writes = f => f.posted.filter(item => item.path.endsWith('/commit/'));
const currentReads = f => f.reads.filter(path => /^\/sis\/applications\/[^/]+\/review\/$/.test(path));
for (const field of ['person', 'evidence', 'receipt']) {
    test('an admissions outcome refuses mismatched ' + field, async ({ page }) => {
        const mode = modes[0], f = await fixture(page, mode, { damage: field });
        await page.getByRole('button', { name: reviewLabel(mode), exact: true }).click();
        if (field === 'receipt') await page.getByRole('button', { name: mode.confirm, exact: true }).press('Enter');
        const drawer = page.locator('#drawer-body');
        await expect(drawer).toContainText('Private workflow details have been cleared');
        await expect(drawer).not.toContainText('Fictional protected reason');
        await expect(drawer).not.toContainText('Fictional evidence.pdf');
        await expect(page.getByRole('button', { name: mode.confirm, exact: true })).toHaveCount(0);
        expect(writes(f)).toHaveLength(field === 'receipt' ? 1 : 0);
        expect(currentReads(f)).toHaveLength(1);
        expect(f.errors).toEqual([]);
    });
}
for (const [index, mode] of modes.entries()) {
    for (const phase of ['command', 'current read']) test(`${mode.name} ${phase} outage keeps the reason, evidence and exact original proof`, async ({ page }) => {
        const f = await fixture(page, mode, phase === 'command' ? { commitFailure: 503 } : { readFailure: 503 });
        await page.getByRole('button', { name: reviewLabel(mode), exact: true }).click();
        await page.getByRole('button', { name: mode.confirm, exact: true }).press('Enter');
        const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
        await expect(retry).toBeEnabled(); await expect(page.getByRole('button', { name: revise(mode), exact: true })).toBeDisabled();
        await page.getByRole('button', { name: 'Back to application', exact: true }).click();
        await page.keyboard.press('Escape'); await page.locator('#record-drawer .btn-close').click();
        await expect(retry).toBeVisible(); await expect(page.locator('#drawer-body')).toContainText('Fictional evidence.pdf');
        await expect(page.locator('#drawer-body')).toContainText('Fictional protected reason and evidence review.');
        if (phase === 'current read') {
            await page.setViewportSize({ width: 320, height: 1000 }); await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
            await retry.focus(); await retry.scrollIntoViewIfNeeded();
            expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
            expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
            if (index === 2) await page.locator('#record-drawer').screenshot({ path: '/tmp/etsis-admission-outcome-retry-phone.png' });
        }
        await retry.press('Enter'); await expect(page.getByRole('heading', { name: 'Fictional Applicant', exact: true })).toBeVisible();
        expect(writes(f)).toHaveLength(2); expect(writes(f)[1].data).toEqual(writes(f)[0].data);
        expect(f.posted.filter(item => item.path.endsWith('/review/'))).toHaveLength(1);
        expect(f.errors).toEqual([]); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    });
    test(`${mode.name} definite refusal requires a fresh proof with the original reason and evidence`, async ({ page }) => {
        const f = await fixture(page, mode, { commitFailure: mode.conflict });
        await page.getByRole('button', { name: reviewLabel(mode), exact: true }).click();
        const confirm = page.getByRole('button', { name: mode.confirm, exact: true }); await confirm.click();
        await expect(page.locator('#drawer-body')).toContainText('This review is no longer current'); await expect(confirm).toBeDisabled();
        await page.getByRole('button', { name: revise(mode), exact: true }).click();
        await expect(page.getByLabel(reason(mode))).toHaveValue('Fictional protected reason and evidence review.');
        await page.getByRole('button', { name: 'Choose evidence', exact: true }).click(); await expect(page.getByLabel('Fictional evidence.pdf', { exact: true })).toBeChecked();
        await page.getByRole('button', { name: reviewLabel(mode), exact: true }).click(); await page.getByRole('button', { name: mode.confirm, exact: true }).click();
        await expect(page.getByRole('heading', { name: 'Fictional Applicant', exact: true })).toBeVisible();
        expect(writes(f)).toHaveLength(2); expect(writes(f)[1].data.review_token).not.toBe(writes(f)[0].data.review_token);
        const reviews = f.posted.filter(item => item.path.endsWith('/review/'));
        expect(reviews).toHaveLength(2); expect(reviews[1].data).toEqual(reviews[0].data); expect(f.errors).toEqual([]);
    });
    test(`${mode.name} denied confirmation or current read clears all private decision context`, async ({ page }) => {
        const f = await fixture(page, mode, index % 2 ? { readFailure: 404 } : { commitFailure: 403 });
        await page.getByRole('button', { name: reviewLabel(mode), exact: true }).click(); await page.getByRole('button', { name: mode.confirm, exact: true }).click();
        await expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
        expect(await page.locator('#drawer-body').innerText()).not.toMatch(/Fictional (?:Applicant|evidence|protected)/);
        await expect(page.getByRole('button', { name: mode.confirm, exact: true })).toHaveCount(0);
        await expect(page.getByRole('button', { name: revise(mode), exact: true })).toHaveCount(0);
        await page.getByRole('button', { name: 'Back to application', exact: true }).click();
        await expect(page.getByRole('heading', { name: 'Fictional Applicant', exact: true })).toBeVisible(); expect(f.errors).toEqual([]);
    });
    test(`${mode.name} late ${index % 2 ? 'application read' : 'confirmation'} cannot restore an inactive drawer`, async ({ page }) => {
        const f = await fixture(page, mode, { delay: index % 2 ? 'read' : 'commit' });
        await page.getByRole('button', { name: reviewLabel(mode), exact: true }).click(); await page.getByRole('button', { name: mode.confirm, exact: true }).click();
        await expect.poll(() => index % 2 ? currentReads(f).length : writes(f).length).toBe(index % 2 ? 2 : 1);
        const before = currentReads(f).length;
        await page.locator('#record-drawer').evaluate(drawer => drawer.classList.remove('show', 'showing'));
        const response = page.waitForResponse(r => r.url().endsWith(index % 2 ? `/applications/${id(1)}/review/` : '/commit/'));
        f.release(); await (await response).finished();
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        await expect(page.locator('#record-drawer')).not.toHaveClass(/\bshow\b/);
        expect(currentReads(f)).toHaveLength(before); expect(f.errors).toEqual([]);
    });
}
test('denied review clears the reason and selected evidence before any decision is submitted', async ({ page }) => {
    const mode = modes[0], f = await fixture(page, mode, { denyReview: true });
    await page.getByRole('button', { name: reviewLabel(mode), exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    await expect(page.getByLabel(reason(mode))).toHaveCount(0); expect(writes(f)).toEqual([]); expect(f.errors).toEqual([]);
});
test('refreshing evidence removes only missing selections and keeps the unchanged file and reason', async ({ page }) => {
    const mode = modes[0], f = await fixture(page, mode);
    const files = '**/sis/applications/*/documents/';
    const missing = { id: id(9), name: 'Fictional evidence.pdf', version: 3, can_select_evidence: true, can_download: true };
    const kept = { id: id(10), name: 'Fictional independent evidence.pdf', version: 2, can_select_evidence: true, can_download: true };
    let list = [missing, kept];
    await page.route(files, route => route.fulfill({ json: { application_id: id(1), channel: 'staff', items: list } }));
    const refresh = page.getByRole('button', { name: 'Refresh evidence choices', exact: true });
    await refresh.click();
    await page.getByLabel(kept.name, { exact: true }).check();
    list = [kept];
    await refresh.click();
    await expect(page.getByText('Some selected files are no longer listed.', { exact: false })).toBeVisible();
    await expect(page.getByLabel(kept.name, { exact: true })).toBeChecked();
    await page.getByRole('button', { name: reviewLabel(mode), exact: true }).click();
    expect(f.posted.filter(item => item.path.endsWith('/decision/review/'))).toHaveLength(0);
    await page.getByRole('button', { name: 'Remove selections for missing files', exact: true }).press('Enter');
    await expect(page.getByLabel(kept.name, { exact: true })).toBeChecked();
    await expect(page.getByLabel(reason(mode))).toHaveValue('Fictional protected reason and evidence review.');
    await page.getByRole('button', { name: reviewLabel(mode), exact: true }).click();
    await expect(page.getByRole('button', { name: mode.confirm, exact: true })).toBeVisible();
    const proposal = f.posted.find(item => item.path.endsWith('/decision/review/'));
    expect(proposal.data.documents).toEqual([{ id: kept.id, version: kept.version }]);
});
test('a denied evidence refresh clears the private draft and cannot send a decision review', async ({ page }) => {
    const mode = modes[0], f = await fixture(page, mode);
    await page.route('**/sis/applications/*/documents/', route => route.fulfill({ status: 403,
        json: { error: 'Fictional private inventory detail' } }));
    await page.getByRole('button', { name: 'Refresh evidence choices', exact: true }).press('Enter');
    const drawer = page.locator('#drawer-body');
    await expect(drawer).toContainText('Private workflow details have been cleared');
    await expect(drawer).not.toContainText('Fictional evidence.pdf');
    await expect(drawer).not.toContainText('Fictional private inventory detail');
    await expect(page.getByLabel(reason(mode))).toHaveCount(0);
    expect(f.posted.filter(item => item.path.endsWith('/decision/review/'))).toHaveLength(0);
});
test('a delayed review cannot reopen a closed decision form', async ({ page }) => {
    const mode = modes[0], f = await fixture(page, mode, { delay: 'review' });
    await page.getByRole('button', { name: reviewLabel(mode), exact: true }).click();
    await expect.poll(() => f.posted.filter(item => item.path.endsWith('/review/')).length).toBe(1);
    await page.locator('#record-drawer').evaluate(drawer => drawer.classList.remove('show', 'showing'));
    const response = page.waitForResponse(r => r.url().endsWith('/decision/review/')); f.release(); await (await response).finished();
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(page.getByRole('button', { name: mode.confirm, exact: true })).toHaveCount(0); expect(writes(f)).toEqual([]); expect(f.errors).toEqual([]);
});
