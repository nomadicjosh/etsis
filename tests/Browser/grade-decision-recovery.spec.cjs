const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
async function fixture(page, approval, rosterOnly = false) {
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
        else if (path.includes('/context/roster/')) result = { can_grade: true, export_revision: "b".repeat(64), items: [{ id: id(5), student_id: student,
            given_name: 'Fictional', family_name: 'Private Student', institutional_id: 'FICT-2', status: 'A', grade_code: 'B' }] };
        else if (path === '/sis/grade-changes/') result.items = state.accepted ? [] : [{ id: requestId, student_id: student,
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
            result = { ...data, request_id: requestId, student_id: student, operation_id:decision, version:3,
                before: { code: 'B' }, grade: { code: 'A', points_milli: 4000 },
                review_token: `fictional-proof-${state.revision}`, credit_unit_summary: approval ? null : {
                    previous_attempted_milli: 3000, previous_completed_milli: 3000, previous_grade_points_milli: 9000,
                    attempted_milli: 1500, completed_milli: 1500, grade_points_milli: 6000 } };
        } else if (path === state.commit) {
            if (state.commitGate) await state.commitGate;
            failure = state.commitFailure;
            if (!failure) state.accepted = true;
            result = approval ? { operation_id: decision, first_version: 3, last_version: 3 } : { recorded: true };
            if (approval && state.commitMismatch) result.operation_id = id(11);
        }
        if (path.includes('/context/roster/')) result.roster_scope = { section_id: path.split('/').at(-2),
            after: data?.after || null, search: data?.search || '', grade_status: data?.grade_status || 'all' };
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
        if (rosterOnly) return state;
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
test('a mismatched grade decision reply retains the original confirmation for receipt recovery', async ({ page }) => {
    const state = await fixture(page, true);
    await review(page, state);
    state.commitMismatch = true;
    await page.getByRole('button', { name: 'Confirm decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    await expect(page.getByRole('button', { name: 'Change review', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Check saved grade correction decision', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Saved grade correction decision', exact: true, level: 3 })).toBeFocused();
    expect(state.calls.filter(call => call.path === state.commit)).toHaveLength(1);
    expect(state.errors).toEqual([]);
});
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

for (const step of ['attendance', 'gradebook-summary', 'score-page', 'grade-history', 'score save', 'attendance save']) {
    test('individual gradebook clears student details after denied ' + step, async ({ page }) => {
        const state = await fixture(page, false, true);
        const base = '/sis/sections/' + id(1) + '/students/' + id(2) + '/';
        const drawer = page.locator('#record-drawer');
        const button = name => drawer.getByRole('button', { name, exact: true });
        const target = step === 'score save' ? '/sis/assignments/' + id(7) + '/scores/'
            : step === 'attendance save' ? '/sis/sections/' + id(1) + '/attendance/' : base + step + '/';
        let rejected = 0;
        await page.route('**/sis/**', async route => {
            const path = new URL(route.request().url()).pathname;
            if (path === target) {
                rejected++;
                return route.fulfill({ status: 403, json: { error: 'Fictional confidential refusal.' } });
            }
            if (path === base + 'attendance/') return route.fulfill({ json: {
                items: [], counts: {}, term: { starts_on: '2026-08-01', ends_on: '2026-12-20' }, next_after: null,
            } });
            if (path === base + 'score-page/') return route.fulfill({ json: {
                items: [{ assignment_id: id(7), assignment_revision: 'a'.repeat(64), title: 'Private score',
                    possible_hundredths: 1000, bonus_hundredths: 0, score_limit_hundredths: 1000,
                    earned_hundredths: 725, version: 1 }], next_after: null,
            } });
            return route.fallback();
        });
        await button('Grade & attendance').click();
        if (step === 'grade-history') await button('Grade history').click();
        if (step === 'score save') {
            await button('Enter score').click();
            await expect(drawer).toContainText('Fictional private student');
            await page.getByLabel('Points earned').fill('8.5');
            await button('Save score').press('Enter');
        }
        if (step === 'attendance save') {
            await button('Record attendance').click();
            await expect(drawer).toContainText('Fictional private student');
            await page.getByLabel('Class date').fill('2026-08-11');
            await page.getByRole('combobox', { name: 'Attendance' }).selectOption('late');
            await button('Save attendance').press('Enter');
        }
        await expect(drawer).toContainText('Private workflow details have been cleared');
        await expect(drawer).not.toContainText(/Fictional private student|FICT-2|Private score|confidential refusal/i);
        await expect(drawer.locator('form, table')).toHaveCount(0);
        expect(rejected).toBe(1);
        expect(state.errors).toEqual([]);
    });
}

for (const step of ['attendance', 'gradebook-summary', 'score-page']) {
    test('registration change during ' + step + ' retires the gradebook until roster refresh', async ({ page }) => {
        const state = await fixture(page, false, true);
        const drawer = page.locator('#record-drawer');
        const button = name => drawer.getByRole('button', { name, exact: true });
        const feeds = ['attendance', 'gradebook-summary', 'score-page'];
        const reads = [];
        await page.route('**/sis/**', async route => {
            const request = route.request();
            const path = new URL(request.url()).pathname;
            const feed = feeds.find(item => path.endsWith('/' + item + '/'));
            if (!feed) return route.fallback();
            const data = JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
            reads.push([feed, request.method(), data?.enrollment_id]);
            if (feed === 'attendance' && step !== feed) return route.fulfill({ json: { items: [], counts: {}, next_after: null } });
            if (feed !== step) return route.fallback();
            return route.fulfill({ status: 409, json: { error: 'Private replacement details' } });
        });
        await button('Grade & attendance').click();
        await expect(drawer.getByRole('alert').filter({ hasText: 'This registration changed' })).toBeFocused();
        await expect(drawer).not.toContainText('Private replacement details');
        await expect(drawer.locator('table, form')).toHaveCount(0);
        await expect(button('Record attendance')).toHaveCount(0);
        await button('Back to roster').press('Enter');
        await expect(button('Grade & attendance')).toBeVisible();
        expect(reads).toEqual(feeds.slice(0, feeds.indexOf(step) + 1).map(feed => [feed, 'POST', id(5)]));
        expect(state.errors).toEqual([]);
    });
}

test('a roster response for a different section clears the roster and export action', async ({ page }) => {
    await fixture(page, false, true);
    const drawer = page.locator('#record-drawer');
    await page.route('**/sis/ui/context/roster/**', route => route.fulfill({ json: {
        can_grade: true, export_revision: 'b'.repeat(64), next_after: null,
        roster_scope: { section_id: id(99), after: null, search: 'Fictional', grade_status: 'all' },
        items: [{ id: id(5), student_id: id(2), given_name: 'Fictional', family_name: 'Wrong Section',
            institutional_id: 'FICT-2', status: 'A', grade_code: 'B' }],
    } }));
    await drawer.getByRole('searchbox').fill('Fictional');
    await drawer.getByRole('button', { name: 'Apply filters', exact: true }).press('Enter');
    await expect(drawer.locator('section[aria-label="Section roster"] [role="alert"]')).toBeFocused();
    await expect(drawer).not.toContainText('Wrong Section');
    await expect(drawer.getByRole('button', { name: 'Export roster page', exact: true })).toHaveCount(0);
});

test('roster privacy closes on the same later page and a filter change retires its pending CSV', async ({ page }) => {
    await fixture(page, false, true);
    const drawer = page.locator('#record-drawer');
    const roster = drawer.getByRole('region', { name: 'Section roster', exact: true }).first();
    const cursors = [];
    let failed = false;
    await page.route('**/sis/ui/context/roster/**', route => {
        const input = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        cursors.push(input.after);
        if (input.after && !failed) {
            failed = true;
            return route.fulfill({ status: 503, json: { error: 'Fictional failed page.' } });
        }
        return route.fulfill({ json: { can_grade: true, export_revision: 'b'.repeat(64), next_after: input.after ? null : id(6),
            roster_scope: { section_id: id(1), after: input.after || null, search: input.search, grade_status: input.grade_status },
            items: [{ id: id(5), student_id: id(2), given_name: 'Fictional',
                family_name: input.after ? 'Later Student' : 'First Student', institutional_id: 'FICT-2',
                status: 'A', grade_code: 'B' }] } });
    });
    await roster.getByRole('button', { name: 'Apply filters', exact: true }).press('Enter');
    const nextPage = roster.getByRole('button', { name: 'Next page', exact: true });
    await expect(nextPage).toBeEnabled();
    await nextPage.press('Enter');
    await expect(roster.getByRole('alert')).toContainText('Retry the same page.');
    await expect(nextPage).toBeDisabled();
    await expect(roster.getByRole('button', { name: 'Export roster page', exact: true })
        .locator('xpath=ancestor::*[@inert]')).toHaveCount(1);
    await roster.getByRole('button', { name: 'Retry page', exact: true }).press('Enter');
    const privacy = roster.getByRole('button', { name: 'Check directory privacy for Fictional Later Student', exact: true });
    await privacy.press('Enter');
    expect(cursors).toEqual(['', id(6), id(6)]);
    await expect(roster.getByRole('region', { name: 'Student directory privacy' })).toContainText('FERPA directory restriction recorded');
    await roster.getByRole('button', { name: 'Close privacy notice', exact: true }).press('Enter');
    await expect(privacy).toBeFocused();
    let release;
    const held = new Promise(resolve => { release = resolve; });
    const path = '/sis/ui/exports/roster/' + id(1) + '/';
    await page.route('**' + path, async route => {
        await held;
        await route.fulfill({ contentType: 'text/csv', body: 'Institutional ID\nFICT-2\n' });
    });
    const downloads = [];
    page.on('download', item => downloads.push(item));
    const started = page.waitForRequest(request => request.url().endsWith(path));
    await roster.getByRole('button', { name: 'Export roster page', exact: true }).press('Enter');
    expect(JSON.parse(new URLSearchParams((await started).postData()).get('_workspace_json')).after).toBe(id(6));
    await privacy.press('Enter');
    await roster.getByRole('searchbox').fill('Fictional');
    await roster.getByRole('button', { name: 'Apply filters', exact: true }).press('Enter');
    await expect(roster).toContainText('Fictional First Student');
    await expect(roster.getByRole('region', { name: 'Student directory privacy' })).toHaveCount(0);
    const finished = page.waitForEvent('requestfinished', request => request.url().endsWith(path));
    release();
    await finished;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    expect(downloads).toHaveLength(0);
});

for (const denied of [true, false]) {
    test('roster download is suppressed after ' + (denied ? 'access denial' : 'drawer closure'), async ({ page }) => {
        const state = await fixture(page, false, true);
        const drawer = page.locator('#record-drawer');
        const downloads = [];
        page.on('download', file => downloads.push(file));
        const path = '/sis/ui/exports/roster/' + id(1) + '/';
        let release;
        const gate = new Promise(resolve => { release = resolve; });
        await page.route('**' + path, async route => {
            await gate;
            if (denied) return route.fulfill({ status: 403, json: { error: 'Private refusal' } });
            return route.fulfill({ contentType: 'text/csv', body: 'Institutional ID\nFICT-2\n' });
        });
        const started = page.waitForRequest(request => request.url().endsWith(path));
        const finished = page.waitForEvent('requestfinished', { predicate: request => request.url().endsWith(path) });
        await drawer.getByRole('button', { name: 'Export roster page', exact: true }).press('Enter');
        await started;
        if (!denied) {
            await page.getByRole('button', { name: 'Close record', exact: true }).click();
            await expect(drawer).toBeHidden();
        }
        release();
        await finished;
        if (denied) {
            await expect(drawer.locator('section[aria-label="Section roster"] [role="alert"]')).toBeFocused();
            await expect(drawer).not.toContainText(/Fictional Private Student|FICT-2|Private refusal/);
            await expect(drawer.getByRole('button', { name: 'Export roster page' })).toHaveCount(0);
        }
        await page.waitForLoadState('networkidle');
        expect(downloads).toHaveLength(0);
        expect(state.errors).toEqual([]);
    });
}

for (const denied of [true, false]) {
    test('filtered roster clears previous details after ' + (denied ? 'access loss' : 'grading loss'), async ({ page }) => {
        const state = await fixture(page, false, true);
        const drawer = page.locator('#record-drawer');
        await expect(drawer.getByRole('button', { name: 'Add assignment', exact: true })).toBeVisible();
        await page.route('**/sis/ui/context/roster/**', route => route.fulfill(denied
            ? { status: 403, json: { error: 'Private refusal' } }
            : { json: { can_grade: false, items: [], next_after: null,
                roster_scope: { section_id: id(1), after: null, search: 'Private search', grade_status: 'all' } } }));
        await drawer.getByRole('searchbox').fill('Private search');
        await drawer.getByRole('button', { name: 'Apply filters' }).press('Enter');
        await expect(drawer.locator('section[aria-label="Section roster"] [role="alert"]')).toBeFocused();
        await expect(drawer).not.toContainText(/FICT-2|Private search|Private refusal|Add assignment|Take attendance/);
        await expect(drawer.getByRole('searchbox')).toHaveCount(0);
        expect(state.errors).toEqual([]);
    });
}
