const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
const modes = {
    load: { confirm: 'Confirm load determination', revise: 'Back to determination editing', review: 'Review load determination', command: '/load/record-confirm/' },
    credits: { confirm: 'Confirm registered-credit correction', revise: 'Revise correction', review: 'Review registered-credit correction', command: '/registered-credits/confirm/' },
    standing: { confirm: 'Confirm changes', revise: 'Keep editing', review: 'Review changes', command: '/standing/commit/' },
};
async function fixture(page, kind, options = {}) {
    const mode = modes[kind], calls = [], errors = [];
    let applied = false, commits = 0, proofs = 0, failed = false, release;
    const held = new Promise(resolve => { release = resolve; });
    let rows = [];
    const program = { id: id(4), code: 'FICT', title: 'Fictional program' }, term = { id: id(5), code: '26/FA', starts_on: '2026-08-01', ends_on: '2026-12-15' };
    const policy = { source: 'global', version_id: id(31), basis: 'current_policy', publication_version: 1,
        published_at: '2026-08-01T12:00:00Z',
        definition: { bands: [{ code: 'FULL', label: 'Fictional full time', min_credits_milli: 0 }] } };
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname, raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null; calls.push({ path, data });
        const current = kind === 'load' ? path.endsWith('/load/determinations/') : kind === 'credits' ? path.endsWith('/registered-credits/view/') : path.endsWith('/standing/');
        if (current && applied && options.delay === 'read') await held;
        if (current && applied && options.readFailure && !failed) { failed = true; return route.fulfill({ status: options.readFailure, json: { error: 'Fictional current-read failure.' } }); }
        let json = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') json = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/operation-id/') json = { id: id(11) };
        else if (path === '/sis/ui/data/students/') json = { items: [{ id: id(1), person_id: id(2), given_name: 'Fictional', family_name: 'Student', institutional_id: 'F-123', active: true }], next_after: null };
        else if (path === `/sis/students/${id(1)}/record/`) json = { id: id(1), person_id: id(2), given_name: 'Fictional', family_name: 'Student', institutional_id: 'F-123', active: true, primary_program: program, entry_term: term, revision: 'fictional-student' };
        else if (path.endsWith('/programs/')) json = { items: [{ id: id(3), program_id: program.id, program_code: program.code, program_title: program.title, term_code: term.code, status: 'active', is_primary: true }], next_after: null };
        else if (path.endsWith('/load/terms/')) json = { student_id: id(1), pursuit_id: id(3), search: data.search, after: data.after, for_records: !!data.for_records,
            items: [term], next_after: null };
        else if (path.endsWith('/load/review/')) json = { status: 'ready', student_id: id(1), pursuit_id: id(3),
            term, term_timing: 'current', program, reviewed_on: '2026-08-10', reviewed_at: '2026-08-10T12:00:00Z',
            basis: 'active_registered_credits', official: false,
            credits_milli: 3000, enrollment_count: 1, classification: policy.definition.bands[0], policy, items: [{ course_code: 'FICT.101', course_title: 'Fictional course', credits_milli: 3000, enrollment_id: id(6), section_id: id(7) }] };
        else if (path.endsWith('/load/determinations/')) json = { student_id: id(1), pursuit_id: id(3), term_id: data.term_id, after: data.after ?? null, items: [], next_after: null };
        else if (path.endsWith('/registered-credits/view/')) json = { course_code: 'FICT.101', course_title: 'Fictional course', term_code: term.code,
            original_registered_milli: 3000, current_registered_milli: applied ? 1500 : 3000, awarded_attempted_milli: 3000, awarded_completed_milli: 3000, expected_version: 0, expected_position: 1, can_correct: true };
        else if (path.endsWith('/standing/')) json = { student_id: id(1), pursuit_id: id(3), rows, revision: 'a'.repeat(64), editable: true, historical_correction: false, program, status: 'active' };
        else if (path === '/sis/academic-standing/choices/') json = { items: [{ id: id(10), code: 'GOOD', title: 'Fictional good standing', active: true, version: 1 }], next_after: null };
        else if (path.endsWith('/load/record-review/')) json = { ...data, operation_id: id(++proofs + 20), revision: 'b'.repeat(64), review_token: `fictional-load-${proofs}`,
            result: { term, program, as_of_date: '2026-08-10', credits_milli: 3000, classification: { ...policy.definition.bands[0] },
                policy, items: [{ course_code: 'FICT.101', course_title: 'Fictional course', credits_milli: 3000 }],
                enrollment_count: 1 } };
        else if (path.endsWith('/registered-credits/review/')) json = { ...data, course_code: 'FICT.101', course_title: 'Fictional course', current_registered_milli: 3000, original_registered_milli: 3000, awarded_attempted_milli: 3000, awarded_completed_milli: 3000, operation_id: id(++proofs + 20), previous_registered_milli: 3000, review_token: `fictional-credits-${proofs}` };
        else if (path.endsWith('/standing/review/')) json = { student_id: id(1), pursuit_id: id(3), ...data, before: [], after: data.rows, operation_id: id(++proofs + 20), review_token: `fictional-standing-${proofs}` };
        else if (path.endsWith(mode.command)) {
            commits++;
            if (commits === 1 && options.commitFailure) return route.fulfill({ status: options.commitFailure, json: { error: 'Fictional command failure.' } });
            applied = true; if (data.rows) rows = data.rows;
            if (options.delay === 'commit') await held;
            json = kind === 'credits' ? { operation_id: data.operation_id, first_version: data.expected_position + 1, last_version: data.expected_position + 1, event_ids: [id(99)] } : kind === 'load' ? { status: 'recorded', operation_id: data.operation_id } : { status: 'updated', operation_id: data.operation_id, version: 1 };
        }
        await route.fulfill({ json, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/'); await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator('#directory-search').fill('Fictional'); await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Student', exact: true }).click();
    if (kind === 'standing') {
        await recordAction(page, 'Academic standing'); await page.getByRole('button', { name: 'Add period', exact: true }).click();
        await page.getByRole('button', { name: 'Use standing', exact: true }).click();
        await page.getByLabel('Effective from', { exact: true }).fill('2026-08-10');
        await page.getByLabel('Reason for change', { exact: true }).fill('Fictional private standing review.');
    } else {
        await recordAction(page, 'Enrollment load'); await page.getByRole('button', { name: 'Review enrollment load', exact: true }).click();
        await page.getByRole('button', { name: /^26\/FA ·/ }).click();
        if (kind === 'credits') {
            await page.getByRole('button', { name: 'Registered credits · FICT.101', exact: true }).click();
            await page.getByLabel('Corrected registered credits', { exact: true }).fill('1.5');
            await page.getByLabel('Reason and institutional evidence', { exact: true }).fill('Fictional private quantity review.');
            await page.getByRole('checkbox', { name: /I verified the institutional registration evidence/ }).check();
        } else await page.getByLabel('Reason for recording load', { exact: true }).fill('Fictional private load review.');
    }
    await page.getByRole('button', { name: mode.review, exact: true }).click();
    return { calls, errors, release };
}
async function saved(page, kind) {
    if (kind === 'load') await expect(page.getByRole('heading', { name: 'Recorded enrollment load · 26/FA', exact: true })).toBeVisible();
    else if (kind === 'credits') await expect(page.getByRole('button', { name: 'Refresh enrollment load', exact: true })).toBeVisible();
    else await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('');
}
for (const kind of Object.keys(modes)) {
    const mode = modes[kind];
    for (const phase of kind === 'credits' ? ['command'] : ['command', 'current read']) test(`${kind} ${phase} uncertainty keeps original facts and proof locked for keyboard retry`, async ({ page }) => {
        const f = await fixture(page, kind, phase === 'command' ? { commitFailure: 503 } : { readFailure: 503 });
        await page.getByRole('button', { name: mode.confirm, exact: true }).press('Enter');
        const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
        await expect(retry).toBeEnabled(); await expect(page.getByRole('button', { name: mode.revise, exact: true })).toBeDisabled();
        await page.keyboard.press('Escape'); await page.locator('#record-drawer .btn-close').click(); await expect(retry).toBeVisible();
        if (phase === 'current read') {
            await page.setViewportSize({ width: 320, height: 1000 }); await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
            await retry.focus(); await retry.scrollIntoViewIfNeeded();
            expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
            expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
            if (kind === 'load') await page.locator('#record-drawer').screenshot({ path: '/tmp/etsis-student-load-recovery-phone.png' });
        }
        await retry.press('Enter'); await saved(page, kind);
        const commands = f.calls.filter(call => call.path.endsWith(mode.command));
        expect(commands).toHaveLength(2); expect(commands[1].data).toEqual(commands[0].data); expect(f.errors).toEqual([]);
    });
    test(`${kind} definite refusal retains the draft and requires a fresh proof`, async ({ page }) => {
        const f = await fixture(page, kind, { commitFailure: 409 });
        await page.getByRole('button', { name: mode.confirm, exact: true }).click();
        await expect(page.locator('#drawer-body')).toContainText('This review is no longer current');
        await expect(page.getByRole('button', { name: mode.confirm, exact: true })).toBeDisabled();
        await page.getByRole('button', { name: mode.revise, exact: true }).click();
        const label = kind === 'load' ? 'Reason for recording load' : kind === 'credits' ? 'Reason and institutional evidence' : 'Reason for change';
        await expect(page.getByLabel(label, { exact: true })).toHaveValue(/Fictional private/);
        if (kind === 'credits') { await expect(page.getByLabel('Corrected registered credits', { exact: true })).toHaveValue('1.5'); await expect(page.getByRole('checkbox', { name: /I verified/ })).toBeChecked(); }
        await page.getByRole('button', { name: mode.review, exact: true }).click(); await page.getByRole('button', { name: mode.confirm, exact: true }).click(); await saved(page, kind);
        const commands = f.calls.filter(call => call.path.endsWith(mode.command));
        expect(commands).toHaveLength(2); expect(commands[1].data.review_token).not.toBe(commands[0].data.review_token); expect(f.errors).toEqual([]);
    });
    test(`${kind} denied current read clears private facts and confirmation controls`, async ({ page }) => {
        const f = await fixture(page, kind, { readFailure: 403 }); await page.getByRole('button', { name: mode.confirm, exact: true }).click();
        if (kind === 'credits') await page.getByRole('button', { name: 'Review current registered credits', exact: true }).click();
        await expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
        expect(await page.locator('#drawer-body').innerText()).not.toMatch(/Fictional private|Fictional course|Fictional good standing/);
        await expect(page.getByRole('button', { name: mode.confirm, exact: true })).toHaveCount(0); expect(f.errors).toEqual([]);
    });
    test(`${kind} late confirmation cannot restore a replaced private task`, async ({ page }) => {
        const f = await fixture(page, kind, { delay: 'commit' }); await page.getByRole('button', { name: mode.confirm, exact: true }).click();
        await expect.poll(() => f.calls.filter(call => call.path.endsWith(mode.command)).length).toBe(1);
        await page.locator('#drawer-body').evaluate(body => { body.replaceChildren(); const fresh = document.createElement('p'); fresh.id = 'later-student-task'; fresh.textContent = 'Fictional later task.'; body.append(fresh); });
        const response = page.waitForResponse(r => r.url().endsWith(mode.command)); f.release(); await (await response).finished();
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        await expect(page.locator('#later-student-task')).toHaveText('Fictional later task.'); expect(f.errors).toEqual([]);
    });
}
