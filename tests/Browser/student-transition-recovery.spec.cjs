const { test, expect } = require('@playwright/test');
const { fixture, accessible, id } = require('./support/student-degree-fixture.cjs');
const drawer = page => page.locator('#record-drawer');
const studio = page => page.locator('dialog.degree-audit-studio');

async function programForm(page, changing = true) {
    const f = await fixture(page);
    const state = { ...f, calls: [], revision: 'first', reviewStatus: 200, commitStatus: 200 };
    await studio(page).getByRole('button', { name: 'Close builder', exact: true }).click();
    await page.route(`**/sis/students/${id(1)}/record/`, async route => {
        state.calls.push({ path: '/record/' });
        await route.fulfill({ json: { id: id(1), person_id: id(10), given_name: 'Alex', family_name: 'Example',
            institutional_id: 'FICTIONAL-1', active: true, primary_program: { id: id(3), code: 'BS.CS', title: 'Computing' },
            entry_term: { id: id(11), code: '26/FA' }, revision: state.revision } });
    });
    await page.route('**/sis/ui/data/programs/**', route => route.fulfill({ json: {
        items: [{ id: id(150), code: 'NEXT', title: 'Fictional new program' }], next_after: null } }));
    await page.route('**/sis/ui/data/terms/**', route => route.fulfill({ json: {
        items: [{ id: id(11), code: '26/FA' }], next_after: null } }));
    await page.route(`**/sis/students/${id(1)}/programs/${changing ? 'change' : 'assign'}/**`, async route => {
        const path = new URL(route.request().url()).pathname;
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        state.calls.push({ path, data });
        const review = path.endsWith('/review/');
        if (review && state.reviewGate) await state.reviewGate;
        if (!review && state.commitGate) await state.commitGate;
        const status = review ? state.reviewStatus : state.commitStatus;
        await route.fulfill({ status, json: status !== 200 ? { error: 'Fictional upstream private explanation.' }
            : review ? { student_id: id(1), program_id: id(150), entry_term_id: id(11),
                assignment_id: id(153), operation_id: changing ? id(154) : id(153),
                before: changing ? { assignment_id: id(2), program_code: 'BS.CS', program_title: 'Computing' } : null,
                source: { program_code: 'NEXT', program_title: 'Fictional new program', entry_term_code: '26/FA', cohort: null },
                effective_on: '2026-08-10', review_token: 'fictional-original-proof' }
                : { assignment_id: id(153), status: 'active', operation_id: changing ? id(154) : id(153),
                    ...(changing ? { from_assignment_id: id(2), previous_status: 'closed' } : {}) } });
    });
    await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    await drawer(page).getByRole('button', { name: changing ? 'Change program' : 'Assign an additional program', exact: true }).click();
    await drawer(page).getByLabel('Academic program', { exact: false }).selectOption(id(150));
    await drawer(page).getByLabel('Program entry term', { exact: false }).selectOption(id(11));
    await drawer(page).getByLabel(changing ? 'Reason for this program change' : 'Reason for this assignment', { exact: false })
        .fill('Fictional retained private reason.');
    state.review = () => drawer(page).getByRole('button', { name: changing ? 'Review program change' : 'Review program assignment', exact: true }).click();
    state.confirm = () => drawer(page).getByRole('button', { name: changing ? 'Confirm program change' : 'Confirm program assignment', exact: true }).click();
    state.revise = () => drawer(page).getByRole('button', { name: changing ? 'Revise program change' : 'Revise assignment', exact: true });
    return state;
}

for (const changing of [true, false]) test(`uncertain ${changing ? 'program change' : 'additional assignment'} retains its original proof and locks revisions`, async ({ page }) => {
    const s = await programForm(page, changing); await s.review(); s.commitStatus = 503;
    await s.confirm();
    await expect(s.revise()).toBeDisabled();
    await expect(drawer(page).getByRole('alert').filter({ hasText: 'The result is uncertain.' })).toBeFocused();
    if (changing) {
        await page.setViewportSize({ width: 320, height: 900 });
        await page.addStyleTag({ content: 'html { font-size: 200%; }' });
        await accessible(page);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    }
    s.commitStatus = 200;
    await drawer(page).getByRole('button', { name: 'Retry original academic decision', exact: true }).click();
    const commits = s.calls.filter(call => call.path.endsWith('/commit/'));
    expect(commits).toHaveLength(2); expect(commits[0].data).toEqual(commits[1].data);
    expect(s.errors).toEqual([]);
});

test('a definite changed program decision reloads current context while preserving its draft', async ({ page }) => {
    const s = await programForm(page); await s.review(); s.commitStatus = 409;
    await s.confirm();
    await expect(drawer(page).getByRole('button', { name: 'Confirm program change', exact: true })).toBeDisabled();
    s.revision = 'fresh'; await s.revise().click();
    await expect(drawer(page).getByLabel('Reason for this program change', { exact: false })).toHaveValue('Fictional retained private reason.');
    await s.review();
    expect(s.calls.filter(call => call.path.endsWith('/review/')).map(call => call.data.revision)).toEqual(['first', 'fresh']);
    expect(s.errors).toEqual([]);
});

for (const stage of ['review', 'commit']) test(`denied program ${stage} clears private fields and original controls`, async ({ page }) => {
    const s = await programForm(page);
    if (stage === 'review') { s.reviewStatus = 403; await s.review(); }
    else { await s.review(); s.commitStatus = 403; await s.confirm(); }
    await expect(drawer(page)).toContainText('Private academic decision details have been cleared');
    await expect(drawer(page)).not.toContainText('Fictional retained private reason.');
    await expect(drawer(page)).not.toContainText('Fictional upstream private explanation.');
    await expect(drawer(page).locator('input, select, textarea')).toHaveCount(0);
    await expect(drawer(page).getByRole('button', { name: /Confirm program|Retry original academic/ })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

for (const stage of ['review', 'commit']) test(`a late program ${stage} reply cannot reopen a closing drawer`, async ({ page }) => {
    const s = await programForm(page);
    if (stage === 'commit') await s.review();
    let release; s[stage === 'review' ? 'reviewGate' : 'commitGate'] = new Promise(resolve => { release = resolve; });
    const reply = page.waitForResponse(r => new URL(r.url()).pathname.endsWith(`/${stage}/`));
    await (stage === 'review' ? s.review() : s.confirm());
    const reads = s.calls.filter(call => call.path === '/record/').length;
    await page.addStyleTag({ content: '#record-drawer { transition-duration: 1s !important; }' });
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    release(); await (await reply).finished();
    await expect(drawer(page)).not.toHaveClass(/show/);
    await expect(drawer(page).getByRole('button', { name: 'Confirm program change', exact: true })).toHaveCount(0);
    expect(s.calls.filter(call => call.path === '/record/')).toHaveLength(reads);
    expect(s.errors).toEqual([]);
});

test('editing a pending program draft suppresses its earlier review', async ({ page }) => {
    const s = await programForm(page);
    let release; s.reviewGate = new Promise(resolve => { release = resolve; });
    const reply = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/review/'));
    await s.review();
    await drawer(page).getByLabel('Reason for this program change', { exact: false }).fill('Fictional newer intent.');
    release(); await (await reply).finished();
    await expect(drawer(page).getByRole('button', { name: 'Review program change', exact: true })).toBeEnabled();
    await expect(drawer(page).getByRole('button', { name: 'Confirm program change', exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

async function reuseForm(page) {
    const f = await fixture(page), base = `/sis/students/${id(1)}/academic-work-pursuits/`;
    const s = { ...f, calls: [], reviewStatus: 200, commitStatus: 200 };
    const target = { id: id(2), program_code: 'NEXT', program_title: 'Receiving program', entry_term_code: '26/FA', status: 'active' };
    const owner = { id: id(120), program_code: 'OLD', program_title: 'Earlier program', entry_term_code: '25/FA', status: 'closed' };
    const work = { id: id(121), course_code: 'ENG.101', course_title: 'Earlier writing', credit_type: 'institutional', term_code: '25/FA', owner, reuse_assignment_ids: [] };
    await page.route(`**${base}**`, async route => {
        const path = new URL(route.request().url()).pathname; s.calls.push(path);
        if (path === base) return route.fulfill({ json: { student_id: id(1), after: null, receiving: target, items: [work], next_after: null } });
        if (path.endsWith('/reuse/receipt/')) {
            return route.fulfill({ json: { receipt: { student_id: id(1), operation_id: id(123), grouped: true,
                target, items: [{ credit_id: id(122), assignment_id: target.id, action: 'approve_reuse',
                    course_code: 'OTHER', course_title: 'Different record', version: 2, applies_now: true,
                    recorded_at: '2026-08-10T12:00:00Z' }], ...s.receipt } } });
        }
        const review = path.endsWith('/review/');
        if (review && s.reviewGate) await s.reviewGate;
        if (!review && s.commitGate) await s.commitGate;
        const status = review ? s.reviewStatus : s.commitStatus;
        await route.fulfill({ status, json: status !== 200 ? { error: 'Fictional private upstream reason.' }
            : review ? { target, items: [work], ...s.override, review_token: 'fictional-reuse-proof', operation_id: id(123) }
                : { approved: 1, assignment_id: target.id, operation_id: id(123) } });
    });
    await studio(page).getByRole('button', { name: 'Work attribution & reuse', exact: true }).click();
    await studio(page).getByRole('checkbox').check();
    await studio(page).getByRole('button', { name: 'Review selected coursework', exact: true }).click();
    await studio(page).getByLabel('Reason and evidence for the selected coursework').fill('Fictional private reuse evidence.');
    return s;
}

test('editing pending reuse evidence suppresses its earlier comparison', async ({ page }) => {
    const s = await reuseForm(page); let release; s.reviewGate = new Promise(resolve => { release = resolve; });
    const reply = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/reuse/review/'));
    await studio(page).getByRole('button', { name: 'Review reuse approvals', exact: true }).click();
    await studio(page).getByLabel('Reason and evidence for the selected coursework').fill('Fictional changed evidence.');
    release(); await (await reply).finished();
    await expect(studio(page).getByRole('button', { name: 'Confirm selected reuse approvals', exact: true })).toHaveCount(0);
    await expect(studio(page).getByLabel('Reason and evidence for the selected coursework')).toHaveValue('Fictional changed evidence.');
    expect(s.errors).toEqual([]);
});

test('denied reuse confirmation clears the selected private work and evidence', async ({ page }) => {
    const s = await reuseForm(page);
    await studio(page).getByRole('button', { name: 'Review reuse approvals', exact: true }).click(); s.commitStatus = 403;
    await studio(page).getByRole('button', { name: 'Confirm selected reuse approvals', exact: true }).click();
    await expect(studio(page)).toContainText('Private academic decision details have been cleared');
    await expect(studio(page)).not.toContainText('Fictional private reuse evidence.');
    await expect(studio(page)).not.toContainText('ENG.101');
    await expect(studio(page)).not.toContainText('Fictional private upstream reason.');
    expect(s.errors).toEqual([]);
});

test('a late accepted reuse reply cannot restore a closed work selector', async ({ page }) => {
    const s = await reuseForm(page);
    await studio(page).getByRole('button', { name: 'Review reuse approvals', exact: true }).click();
    let release; s.commitGate = new Promise(resolve => { release = resolve; });
    const reply = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/reuse/commit/'));
    await studio(page).getByRole('button', { name: 'Confirm selected reuse approvals', exact: true }).click();
    await studio(page).getByRole('button', { name: 'Close builder', exact: true }).click();
    release(); await (await reply).finished();
    await expect(studio(page)).toHaveCount(0);
    expect(s.calls.filter(path => path.endsWith('/academic-work-pursuits/'))).toHaveLength(1);
    expect(s.errors).toEqual([]);
});

test('a changed receiving pursuit clears the comparison before any approval', async ({ page }) => {
    const s = await reuseForm(page);
    s.override = { target: { id: id(153), program_title: 'Wrong pursuit' } };
    await studio(page).getByRole('button', { name: 'Review reuse approvals', exact: true }).click();
    await expect(studio(page)).not.toContainText('Fictional private reuse evidence.');
    await expect(studio(page)).not.toContainText('Wrong pursuit');
    await expect(studio(page).getByRole('button', { name: 'Confirm selected reuse approvals' })).toHaveCount(0);
    expect(s.calls.filter(path => path.endsWith('/commit/'))).toHaveLength(0);
    expect(s.errors).toEqual([]);
});

test('a different credit cannot settle an uncertain group and a foreign receipt clears private work', async ({ page }) => {
    const s = await reuseForm(page);
    const control = name => studio(page).getByRole('button', { name, exact: true });
    s.commitStatus = 503;
    await control('Review reuse approvals').click();
    await control('Confirm selected reuse approvals').click();
    await control('Check saved coursework decision').click();
    await expect(studio(page)).toContainText('No matching coursework receipt could be verified.');
    await expect(control('Revise reason')).toBeDisabled();
    await expect(studio(page)).not.toContainText('Different record');
    s.receipt = { student_id: id(109) };
    await control('Check saved coursework decision').click();
    await expect(control('Check saved coursework decision')).toHaveCount(0);
    await expect(studio(page)).not.toContainText('Fictional private reuse evidence.');
    await expect(studio(page)).not.toContainText('ENG.101');
    expect(s.calls.filter(path => path.endsWith('/commit/'))).toHaveLength(1);
    expect(s.errors).toEqual([]);
});
