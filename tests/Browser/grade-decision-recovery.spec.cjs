const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
async function fixture(page, approval) {
    const state = { calls: [], errors: [], commitFailure: null, readFailure: null, reviewGate: null, commitGate: null,
        accepted: false, revision: 0 };
    const section = id(1), student = id(2), requestId = id(3), grade = id(4), decision = id(10);
    state.commit = approval ? `/sis/grade-changes/${requestId}/commit/` : `/sis/sections/${section}/final-grades/commit/`;
    state.read = approval ? `/sis/grade-changes/${requestId}/` : `/sis/sections/${section}/students/${student}/grade-choices/`;
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const request = route.request(), path = new URL(request.url()).pathname;
        const data = request.postData() ? JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')) : null;
        state.calls.push({ path, data });
        let result = { items: [], next_after: null }, failure;
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.endsWith('/directory-privacy/')) result = { student_id: student, name: 'Fictional private student',
            institutional_id: 'FICT-2', status: 'restricted', directory_sharing_restricted: false, as_of: '2026-08-20', timezone: 'UTC' };
        else if (path === '/sis/ui/data/teaching/') result.items = [{ id: section, code: 'FICT.101', course_title: 'Fictional course' }];
        else if (path.includes('/context/roster/')) result = { can_grade: true, items: [{ id: id(5), student_id: student,
            given_name: 'Fictional', family_name: 'Private Student', institutional_id: 'FICT-2', status: 'A', grade_code: 'B' }] };
        else if (path === '/sis/grade-changes/') result.items = state.accepted ? [] : [{ id: requestId,
            institutional_id: 'FICT-2', course_code: 'FICT.101', before: 'B', proposed: 'A' }];
        else if (path === state.read) {
            failure = state.readFailure;
            if (approval) result = { id: requestId, student_id: student, institutional_id: 'FICT-2', course_code: 'FICT.101',
                status: state.accepted ? 'approved' : 'pending', before: { code: 'B' }, grade: { code: 'A' },
                reason: 'Fictional private institutional evidence.', effective_at: '2026-08-20T12:00:00Z', can_approve: !state.accepted };
            else result = { enrollment_id: id(5), posted: true, can_amend: true, can_correct_credit_units: true,
                current_grade_code: 'B', current_version: state.revision, effective_on_default: '2026-08-20',
                current_credit_quantities: { attempted_milli: 3000 }, items: [{ id: grade, code: 'A', points_milli: 4000 }] };
        } else if (path === `/sis/grade-changes/${requestId}/receipts/${decision}/` && state.accepted) {
            result = {request_id:requestId,student_id:student,operation_id:decision,version:3,outcome:'approved',
                effective_at:'2026-08-20T12:00:00Z',recorded_at:'2026-08-20T13:00:00Z',grade_code:'A'};
        } else if (path.endsWith('/review/')) {
            if (state.reviewGate) await state.reviewGate;
            result = { ...data, request_id: requestId, student_id: student, operation_id:decision, version:3, grade: { code: 'A', points_milli: 4000 },
                review_token: `fictional-proof-${state.revision}`, credit_unit_summary: approval ? null : {
                    previous_attempted_milli: 3000, previous_completed_milli: 3000, previous_grade_points_milli: 9000,
                    attempted_milli: 1500, completed_milli: 1500, grade_points_milli: 6000 } };
        } else if (path === state.commit) {
            if (state.commitGate) await state.commitGate;
            failure = state.commitFailure; if (!failure) state.accepted = true; result = { recorded: true };
        }
        await route.fulfill({ status: failure || 200, json: failure ? { error: 'Fictional private failure.' } : result,
            headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    if (approval) {
        await page.locator('.workspace-nav-link[data-workspace="students"]').click();
        await page.getByRole('button', { name: 'Review requested grade corrections', exact: true }).click();
        await page.getByRole('button', { name: 'Review request', exact: true }).click();
    } else {
        await page.locator('.workspace-nav-link[data-workspace="teaching"]').click();
        await page.getByRole('button', { name: 'FICT.101', exact: true }).click();
        await page.getByRole('button', { name: 'Grade & attendance', exact: true }).click();
        await page.getByRole('button', { name: 'Review final grade', exact: true }).click();
        await page.getByRole('combobox', { name: 'Institutional grade', exact: true }).selectOption(grade);
        await page.getByLabel('Correct credit units', { exact: true }).check();
        await page.getByLabel('Corrected attempted credits', { exact: false }).fill('1.5');
    }
    state.reason = approval ? 'Reason for decision' : 'Reason for correction';
    state.review = approval ? 'Review decision' : 'Review final grade';
    state.confirm = approval ? 'Confirm decision' : 'Confirm final grade';
    await page.getByRole('textbox', { name: state.reason, exact: true }).fill('Fictional private retained draft.');
    return state;
}
async function review(page, state) {
    await page.getByRole('button', { name: state.review, exact: true }).click();
    await expect(page.getByRole('button', { name: state.confirm, exact: true })).toBeVisible();
}
for (const approval of [false, true]) {
    const name = approval ? 'independent grade decision' : 'individual grade correction';
    for (const readFailure of [null, 409, 503]) test(`${name} locks the original proof after ${readFailure ? `accepted-command/current-read ${readFailure}` : 'command 503'} and recovers by keyboard`, async ({ page }) => {
        const state = await fixture(page, approval); await review(page, state);
        if (readFailure) state.readFailure = readFailure; else state.commitFailure = 503;
        await page.getByRole('button', { name: state.confirm, exact: true }).click();
        const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
        await expect(retry).toBeEnabled(); await expect(page.getByRole('button', { name: 'Change review', exact: true })).toBeDisabled();
        await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeVisible();
        await page.getByRole('button', { name: 'Close record', exact: true }).click();
        await expect(page.locator('#record-drawer')).toBeVisible();
        await page.setViewportSize({ width: 320, height: 950 }); await page.addStyleTag({ content: 'html { font-size: 200%; }' });
        expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        if (approval && readFailure === 409) {
            await retry.scrollIntoViewIfNeeded();
            await page.screenshot({ path: '/tmp/etsis-grade-decision-recovery-phone.png' });
        }
        state.readFailure = null; state.commitFailure = null;
        await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
        const commits = state.calls.filter(call => call.path === state.commit); expect(commits).toHaveLength(2);
        expect(commits[0].data).toEqual(commits[1].data); expect(state.errors).toEqual([]);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    });
    test(`${name} keeps the draft and refreshes the actual source after a definite conflict`, async ({ page }) => {
        const state = await fixture(page, approval); await review(page, state); state.commitFailure = 409;
        await page.getByRole('button', { name: state.confirm, exact: true }).click();
        await expect(page.getByRole('button', { name: state.confirm, exact: true })).toBeDisabled();
        await expect(page.locator('#drawer-body')).toContainText('This review is no longer current');
        const reads = state.calls.filter(call => call.path === state.read).length;
        state.revision++; state.commitFailure = null;
        await page.getByRole('button', { name: 'Change review', exact: true }).click();
        await expect(page.getByRole('textbox', { name: state.reason, exact: true })).toHaveValue('Fictional private retained draft.');
        if (!approval) {
            await expect(page.getByLabel('Correct credit units', { exact: true })).toBeChecked();
            await expect(page.getByLabel('Corrected attempted credits', { exact: false })).toHaveValue('1.5');
        }
        expect(state.calls.filter(call => call.path === state.read)).toHaveLength(reads + 1);
        await review(page, state); await page.getByRole('button', { name: state.confirm, exact: true }).click();
        await expect.poll(() => state.calls.filter(call => call.path === state.commit).length).toBe(2);
        const commits = state.calls.filter(call => call.path === state.commit);
        expect(commits[0].data.review_token).not.toBe(commits[1].data.review_token);
    });
    test(`${name} retains its draft when the explicit source refresh fails`, async ({ page }) => {
        const state = await fixture(page, approval); await review(page, state); state.commitFailure = 409;
        await page.getByRole('button', { name: state.confirm, exact: true }).click();
        await expect(page.getByRole('button', { name: state.confirm, exact: true })).toBeDisabled();
        state.readFailure = 503;
        await page.getByRole('button', { name: 'Change review', exact: true }).click();
        await expect(page.locator('#drawer-error')).toContainText('Fictional private failure');
        await expect(page.locator('#drawer-body')).toContainText('Fictional private retained draft.');
        await expect(page.getByRole('button', { name: state.confirm, exact: true })).toBeDisabled();
        state.readFailure = null;
        await page.getByRole('button', { name: 'Change review', exact: true }).click();
        await expect(page.getByRole('textbox', { name: state.reason, exact: true })).toHaveValue('Fictional private retained draft.');
        if (!approval) await expect(page.getByLabel('Corrected attempted credits', { exact: false })).toHaveValue('1.5');
    });
    test(`${name} clears private fields and named privacy status after a denied current read`, async ({ page }) => {
        const state = await fixture(page, approval); await review(page, state); state.readFailure = 403;
        await page.getByRole('button', { name: state.confirm, exact: true }).click();
        await expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
        await expect(page.locator('#drawer-body')).not.toContainText('Fictional private');
        await expect(page.getByRole('button', { name: 'Change review', exact: true })).toHaveCount(0);
        await expect(page.getByRole('region', { name: 'Student directory privacy', exact: true })).not.toContainText('Fictional private student');
    });
    for (const stage of ['review', 'commit']) test(`${name} ignores a late ${stage} after independent task replacement`, async ({ page }) => {
        const state = await fixture(page, approval); let release;
        const waiting = new Promise(resolve => { release = resolve; });
        if (stage === 'review') { state.reviewGate = waiting; await page.getByRole('button', { name: state.review, exact: true }).click(); }
        else { await review(page, state); state.commitGate = waiting; await page.getByRole('button', { name: state.confirm, exact: true }).click(); }
        const path = stage === 'commit' ? state.commit : approval ? `/sis/grade-changes/${id(3)}/review/` : `/sis/sections/${id(1)}/final-grades/review/`;
        await expect.poll(() => state.calls.some(call => call.path === path)).toBe(true);
        const reads = state.calls.filter(call => call.path === state.read).length;
        await page.locator('#drawer-body').evaluate(root => { root.replaceChildren(); const p = document.createElement('p'); p.textContent = 'Replacement task'; root.append(p); });
        const finished = page.waitForResponse(response => new URL(response.url()).pathname === path); release(); await finished;
        await page.waitForLoadState('networkidle');
        await expect(page.locator('#drawer-body')).toHaveText('Replacement task');
        expect(state.calls.filter(call => call.path === state.read)).toHaveLength(reads);
    });
}


test('saved approval is keyboard readable at narrow width and does not display the review narrative', async ({ page }) => {
    const state = await fixture(page, true);
    await review(page, state);state.readFailure = 503;
    await page.getByRole('button',{name:'Confirm decision',exact:true}).click();
    await expect(page.getByRole('button',{name:'Retry original request',exact:true})).toBeEnabled();
    await page.getByRole('button',{name:'Check saved grade correction decision',exact:true}).press('Enter');
    const body = page.locator('#drawer-body');
    await expect(body.getByRole('heading',{name:'Saved grade correction decision',exact:true})).toBeFocused();
    await expect(body).toContainText('Approved');
    await expect(body).not.toContainText('Fictional private retained draft.');
    expect(state.calls.filter(call => call.path === state.commit)).toHaveLength(1);
    await page.setViewportSize({width:320,height:950});await page.addStyleTag({content:'html {font-size:200%}'});
    expect(await body.evaluate(element => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
    const scan = await new AxeBuilder({page}).include('#record-drawer').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
});
