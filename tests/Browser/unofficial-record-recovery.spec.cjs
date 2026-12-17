const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture: owner, id, student } = require('./support/owner-transcript-fixture.cjs');
const dialog = page => page.locator('#campus-dialog');
const academic = page => page.getByRole('button', { name: /^View unofficial record ·/ });
const ceu = page => page.getByRole('button', { name: 'View CEU record', exact: true });
const gate = () => { let release; const promise = new Promise(resolve => { release = resolve; }); return { promise, release }; };
async function setup(page) {
    const ownerState = await owner(page), s = { calls: [], faults: {}, gates: {}, wrongScope: false };
    await page.route('**/portal/api/students/*/transcript/**', async route => {
        const url = new URL(route.request().url()), stage = url.pathname.endsWith('/layouts/') ? 'choices' : 'record';
        const purpose = url.searchParams.get('purpose') || 'academic', selected = url.searchParams.getAll('assignment_ids[]');
        s.calls.push({ stage, purpose, selected, path: url.pathname + url.search });
        if (s.gates[stage]) await s.gates[stage];
        if (s.faults[stage]) return route.fulfill({ status: s.faults[stage], json: { error: 'Fictional private diagnostic that must not appear.' } });
        const result = stage === 'record' ? { student_id: student, purpose,
            ...(purpose === 'academic' ? {} : { award_count: 1, earned_ceu_milli: 1250 }), items: [{ term_code: '26/FA', course_code: purpose === 'academic' ? 'FICT.A' : 'FICT.CEU',
            course_title: purpose === 'academic' ? 'Fictional academic work' : 'Fictional independent CEU work',
            ...(purpose === 'academic' ? { id: id(73), student_id: student, credit_type: 'institutional', completed_milli: 3000, grade_code: 'P' }
                : { term_label_retained: true, earned_ceus: { earned_milli: 1250, completed_on: '2026-08-09' } }) }] }
            : { student_id: student, purpose, audience: 'owner', assignment_ids: s.wrongScope ? [id(99)] : selected, default: 'classic-letter',
                items: s.layouts ?? [{ code: 'classic-letter', label: 'Classic · Letter' }, { code: 'modern-a4', label: 'Modern · A4' }],
                calculation_profiles: purpose === 'academic' ? [{ id: id(80), code: 'FICT', label: 'Fictional comparison' }] : [],
                pursuits: purpose === 'academic' ? [{ id: id(81), code: 'OLD', title: 'Fictional earlier pursuit', entry_term_code: '26/FA', status: 'closed' },
                    { id: id(82), code: 'NEXT', title: 'Fictional later pursuit', entry_term_code: '27/FA', status: 'active' }] : [] };
        if (stage === 'record') s.alter?.(result);
        else s.alterChoices?.(result);
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    s.errors = ownerState.errors; return s;
}
async function open(page, purpose = 'academic') {
    await (purpose === 'academic' ? academic(page) : ceu(page)).click();
    await expect(dialog(page)).toBeVisible();
}
for (const [name, purpose, alter] of [
    ['another student', 'academic', data => data.student_id = id(96)],
    ['another credit owner', 'academic', data => data.items[0].student_id = id(96)],
    ['a duplicate credit', 'academic', data => data.items.push(data.items[0])],
    ['invalid credits', 'academic', data => data.items[0].completed_milli = ''],
    ['another record purpose', 'continuing_education', data => data.purpose = 'academic'],
    ['a mismatched CEU total', 'continuing_education', data => data.earned_ceu_milli = 1251],
    ['a missing CEU award', 'continuing_education', data => data.items = []],
    ['an unverified term source', 'continuing_education', data => delete data.items[0].term_label_retained],
    ['an impossible completion date', 'continuing_education', data => data.items[0].earned_ceus.completed_on = '2026-02-30'],
    ['a mixed academic record', 'continuing_education', data => data.items[0].grade_code = 'A'],
]) {
    test('unofficial reader clears ' + name + ' before offering copies', async ({ page }) => {
        const s = await setup(page); s.alter = alter; await open(page, purpose);
        await expect(dialog(page).getByRole('alert')).toContainText('Private transcript details have been cleared');
        await expect(dialog(page)).not.toContainText('FICT.');
        await expect(dialog(page).getByRole('button', { name: /Print or download/ })).toHaveCount(0);
    });
}
test('unofficial reader keeps unavailable credits distinct from zero and identifies current term labels', async ({ page }) => {
    const s = await setup(page);
    s.alter = data => {
        const row = data.items[0]; row.completed_milli = null;
        data.items.push({ ...row, id: id(74), term_label_retained: 1, credit_type: 'transfer', status: 'V', completed_milli: 0, grade_code: null });
    };
    await open(page);
    const rows = dialog(page).locator('tbody tr');
    await expect(rows.first()).toContainText('Current term label');
    await expect(rows.first()).toContainText('Unavailable');
    await expect(rows.last()).not.toContainText('Current term label');
    await expect(rows.last()).toContainText('Transfer credit');
    await expect(rows.last()).toContainText('Voided');
    await expect(rows.last().getByRole('cell', { name: '0', exact: true })).toBeVisible();
});
async function choices(page, purpose = 'academic') {
    await open(page, purpose);
    await dialog(page).getByRole('button', { name: purpose === 'academic' ? 'Print or download' : 'Print or download CEU record', exact: true }).click();
    await expect(dialog(page).getByLabel('Choose an unofficial layout', { exact: true })).toBeVisible();
}
for (const purpose of ['academic', 'continuing_education']) {
    test(`${purpose} record failure stays local and keyboard reload repeats the same private read`, async ({ page }) => {
        const s = await setup(page); s.faults.record = 503; await open(page, purpose);
        await expect(dialog(page).getByRole('alert')).toBeFocused(); await expect(dialog(page)).not.toContainText('Fictional private diagnostic');
        await expect(page.locator('#campus-error')).toBeHidden(); s.faults = {};
        await dialog(page).getByRole('button', { name: 'Reload unofficial record', exact: true }).press('Enter');
        await expect(dialog(page)).toContainText(purpose === 'academic' ? 'FICT.A' : 'FICT.CEU');
        expect(s.calls.map(c => c.path)).toEqual([s.calls[0].path, s.calls[0].path]); expect(s.errors).toEqual([]);
    });
    for (const code of [403, 404]) test(`${purpose} denied record ${code} clears private details without a stale retry`, async ({ page }) => {
        const s = await setup(page); s.faults.record = code; await open(page, purpose);
        await expect(dialog(page).getByRole('alert')).toContainText('Private transcript details have been cleared');
        await expect(dialog(page).getByRole('alert')).toBeFocused(); await expect(dialog(page).getByRole('button', { name: 'Reload unofficial record', exact: true })).toHaveCount(0);
        await expect(dialog(page)).not.toContainText('FICT.001'); await expect(dialog(page)).not.toContainText('Fictional private diagnostic'); expect(s.errors).toEqual([]);
    });
    test(`${purpose} expired record follows normal sign-in navigation`, async ({ page }) => {
        const s = await setup(page); s.faults.record = 401; await open(page, purpose).catch(() => {});
        await expect(page).toHaveURL(/\/login\/$/); expect(s.errors).toEqual([]);
    });
    for (const code of [null, 403]) test(`${purpose} late ${code || 'success'} after native close cannot restore a record`, async ({ page }) => {
        const s = await setup(page), g = gate(); s.gates.record = g.promise;
        await open(page, purpose); await expect.poll(() => s.calls.length).toBe(1); await page.keyboard.press('Escape'); await expect(dialog(page)).toBeHidden();
        if (code) s.faults.record = code; const response = page.waitForResponse(r => r.url().includes(`/students/${student}/transcript/`)); g.release(); await response;
        await page.waitForLoadState('networkidle'); await expect(page.locator('#campus-dialog-body')).toBeEmpty(); await expect(page.locator('#campus-error')).toBeHidden();
        s.faults = {}; s.gates = {}; await open(page, purpose); await expect(dialog(page).getByRole('table')).toContainText(purpose === 'academic' ? 'FICT.A' : 'FICT.CEU'); expect(s.errors).toEqual([]);
    });
    test(`${purpose} pagehide suppresses pending records and preserves no private browser storage`, async ({ page }) => {
        const s = await setup(page), g = gate(); s.gates.record = g.promise; await open(page, purpose);
        await page.evaluate(() => dispatchEvent(new PageTransitionEvent('pagehide'))); g.release(); await page.waitForLoadState('networkidle');
        await expect(page.locator('#campus-dialog-body')).toBeEmpty(); await expect(page.locator('#campus-service-content')).toContainText('Sign in');
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
    });
    test(`${purpose} closed chooser ignores its delayed layout reply`, async ({ page }) => {
        const s = await setup(page); await open(page, purpose); const g = gate(); s.gates.choices = g.promise;
        await dialog(page).getByRole('button', { name: purpose === 'academic' ? 'Print or download' : 'Print or download CEU record', exact: true }).click();
        await expect.poll(() => s.calls.filter(c => c.stage === 'choices').length).toBe(1); await page.keyboard.press('Escape'); await expect(dialog(page)).toBeHidden();
        g.release(); await page.waitForLoadState('networkidle'); await expect(page.locator('#campus-dialog-body')).toBeEmpty(); expect(s.errors).toEqual([]);
    });
}
for (const code of [null, 403]) test(`a replaced academic record ignores earlier ${code || 'success'} without changing the CEU view`, async ({ page }) => {
    const s = await setup(page), g = gate(); s.gates.record = g.promise; await open(page); await expect.poll(() => s.calls.length).toBe(1);
    s.gates = {}; await ceu(page).dispatchEvent('click'); await expect(dialog(page)).toContainText('FICT.CEU');
    if (code) s.faults.record = code; g.release(); await page.waitForLoadState('networkidle');
    await expect(dialog(page)).toContainText('FICT.CEU'); await expect(dialog(page)).not.toContainText('FICT.A'); await expect(dialog(page).getByRole('alert')).toHaveCount(0); expect(s.errors).toEqual([]);
});
for (const code of [403, 404]) test(`denied copy choices ${code} clear the surrounding named record`, async ({ page }) => {
    const s = await setup(page); await choices(page); s.faults.choices = code;
    await dialog(page).getByLabel('Academic work to include', { exact: true }).selectOption(id(81));
    await expect(dialog(page).getByRole('alert')).toContainText('Private transcript details have been cleared');
    await expect(dialog(page)).not.toContainText('FICT.001'); await expect(dialog(page).getByRole('table')).toHaveCount(0);
    await expect(dialog(page).getByRole('link')).toHaveCount(0); await expect(dialog(page).getByRole('alert')).toBeFocused(); expect(s.errors).toEqual([]);
});
test('copy-choice retry retains the exact pursuit and available layout while old links and calculations stay cleared', async ({ page }) => {
    const s = await setup(page); await choices(page); await dialog(page).getByLabel('Transcript calculation profile', { exact: true }).selectOption(id(80));
    await dialog(page).getByLabel('Choose an unofficial layout', { exact: true }).selectOption('modern-a4');
    s.faults.choices = 503; await dialog(page).getByLabel('Academic work to include', { exact: true }).selectOption(id(81));
    await expect(dialog(page).getByRole('link')).toHaveCount(0); await expect(dialog(page).getByRole('alert')).toBeFocused(); s.faults = {};
    await dialog(page).getByRole('button', { name: 'Reload copy choices', exact: true }).press('Enter');
    await expect(dialog(page).getByLabel('Academic work to include', { exact: true })).toHaveValue(id(81));
    await expect(dialog(page).getByLabel('Transcript calculation profile', { exact: true })).toHaveValue('');
    await expect(dialog(page).getByLabel('Choose an unofficial layout', { exact: true })).toHaveValue('modern-a4');
    expect(s.calls.filter(c => c.stage === 'choices').slice(-2).map(c => c.selected)).toEqual([[id(81)], [id(81)]]);
    await expect(dialog(page).getByRole('link', { name: 'View printable copy', exact: true })).toHaveAttribute('href', new RegExp(`assignment_ids\\[\\]=${id(81)}$`)); expect(s.errors).toEqual([]);
});
test('a layout that disappears does not silently produce a copy from the default', async ({ page }) => {
    const s = await setup(page); await choices(page);
    const layout = dialog(page).getByLabel('Choose an unofficial layout', { exact: true });
    const scope = dialog(page).getByLabel('Academic work to include', { exact: true });
    const printable = dialog(page).getByRole('link', { name: 'View printable copy', exact: true });
    await layout.selectOption('modern-a4');
    s.layouts = [{ code: 'classic-letter', label: 'Classic · Letter' }];
    await scope.selectOption(id(81));
    await expect(layout).toHaveValue('');
    await expect(layout).toBeFocused();
    await expect(layout).toHaveAccessibleDescription(/Your previous layout is unavailable/);
    await expect(printable).toHaveCount(0);
    await layout.selectOption('classic-letter');
    await expect(printable).toHaveAttribute('href', /layout_code=classic-letter/);
    s.layouts = [];
    await scope.selectOption(id(82));
    await expect(layout).toBeDisabled();
    await expect(dialog(page).getByRole('status').filter({ hasText: 'No unofficial layouts are available' })).toBeFocused();
    await expect(printable).toHaveCount(0);
    expect(s.errors).toEqual([]);
});
for (const [name, purpose, alter] of [
    ['another student', 'academic', data => data.student_id = id(90)],
    ['staff choices', 'academic', data => data.audience = 'staff'],
    ['a different purpose', 'academic', data => data.purpose = 'continuing_education'],
    ['a repeated pursuit', 'academic', data => data.pursuits.push(data.pursuits[0])],
    ['an unknown pursuit status', 'academic', data => data.pursuits[0].status = 'unknown'],
    ['a repeated profile', 'academic', data => data.calculation_profiles.push(data.calculation_profiles[0])],
    ['academic profiles on CEU choices', 'continuing_education', data => data.calculation_profiles.push({ id: id(88), code: 'TEST', label: 'Private' })],
]) {
    test('copy choices clear the surrounding record for ' + name, async ({ page }) => {
        const s = await setup(page); s.alterChoices = alter; await open(page, purpose);
        await dialog(page).getByRole('button', { name: /^Print or download/ }).click();
        await expect(dialog(page).getByRole('alert')).toContainText('Private transcript details have been cleared');
        await expect(dialog(page)).not.toContainText('FICT.');
        await expect(dialog(page).getByRole('link')).toHaveCount(0);
    });
}
test('an unknown default layout requires a reload before any copy can be opened', async ({ page }) => {
    const s = await setup(page); s.alterChoices = data => data.default = 'missing'; await open(page);
    await dialog(page).getByRole('button', { name: 'Print or download', exact: true }).click();
    const retry = dialog(page).getByRole('button', { name: 'Reload copy choices' });
    await expect(retry).toBeVisible(); await expect(dialog(page).getByRole('link')).toHaveCount(0);
    s.alterChoices = null; await retry.click();
    await expect(dialog(page).getByRole('link', { name: 'View printable copy' })).toBeVisible();
});
test('mismatched copy scope clears both the chooser and the surrounding record', async ({ page }) => {
    const s = await setup(page); await choices(page); s.wrongScope = true;
    await dialog(page).getByLabel('Academic work to include', { exact: true }).selectOption(id(81));
    await expect(dialog(page).getByRole('alert')).toContainText('Private transcript details have been cleared');
    await expect(dialog(page).getByRole('table')).toHaveCount(0); await expect(dialog(page).getByRole('link')).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('unofficial record and copy recovery reflow at 320 pixels with twice the text size and return keyboard focus', async ({ page }) => {
    const s = await setup(page); s.faults.record = 503; await open(page);
    const retry = dialog(page).getByRole('button', { name: 'Reload unofficial record', exact: true }); await expect(retry).toBeVisible();
    const size = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize));
    await page.setViewportSize({ width: 320, height: 1000 }); await page.locator('html').evaluate(e => e.style.setProperty('font-size', '200%', 'important'));
    expect(await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
    expect((await new AxeBuilder({ page }).include('#campus-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await dialog(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
    await page.screenshot({ path: '/tmp/etsis-unofficial-record-recovery.png' }); s.faults = {}; await retry.press('Enter');
    await expect(dialog(page).getByRole('table')).toContainText('FICT.A'); await page.keyboard.press('Escape'); await expect(academic(page)).toBeFocused(); expect(s.errors).toEqual([]);
});

async function staffSetup(page) {
    const state = { faults: {}, gates: {}, calls: [] };
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const stage = path.endsWith('/transcript/layouts/') ? 'choices' : path.endsWith('/transcript/') ? 'record' : null;
        if (stage) {
            state.calls.push(stage); if (state.gates[stage]) await state.gates[stage];
            if (state.faults[stage]) return route.fulfill({ status: state.faults[stage], json: { error: 'Fictional private source diagnostic.' } });
        }
        let json = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') json = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/students/') json.items = [{ id: student, person_id: id(1), given_name: 'Fictional', family_name: 'Record', institutional_id: 'FICT.001', active: true }];
        else if (path.endsWith('/record/')) json = { id: student, person_id: id(1), given_name: 'Fictional', family_name: 'Record', institutional_id: 'FICT.001', active: true,
            primary_program: { code: 'FICT', title: 'Fictional program' }, entry_term: { code: '26/FA' } };
        else if (path.endsWith('/directory-privacy/')) json = { student_id: student, name: 'Fictional Record', institutional_id: 'FICT.001',
            status: 'restricted', directory_sharing_restricted: true, as_of: '2026-08-10', timezone: 'UTC' };
        else if (path.endsWith('/transcript/')) json = { student_id: student, credits: [{ id: id(75),
            student_id: state.wrongOwner ? id(99) : student, credit_type: 'institutional', course_code: 'FICT.A', course_title: 'Fictional academic work', term_code: '26/FA', grade_code: 'P' }] };
        await route.fulfill({ json, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/workspace/students/'); await page.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await page.getByLabel('Search this workspace', { exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Fictional Record', exact: true }).click();
    state.errors = errors; return state;
}
test('staff transcript clears another student’s credit before showing record actions', async ({ page }) => {
    const s = await staffSetup(page); s.wrongOwner = true;
    await page.getByRole('button', { name: 'View transcript', exact: true }).click();
    const drawer = page.locator('#record-drawer');
    await expect(drawer).toContainText('Private transcript details have been cleared');
    await expect(drawer).not.toContainText('FICT.A');
    await expect(drawer).not.toContainText('Fictional Record');
    await expect(drawer.getByRole('button', { name: /^Print or download/ })).toHaveCount(0);
});
for (const stage of ['record', 'choices']) for (const code of [403, 404]) test(`staff ${stage} denial ${code} clears the transcript and its named privacy notice`, async ({ page }) => {
    const s = await staffSetup(page); s.faults[stage] = code;
    await page.getByRole('button', { name: 'View transcript', exact: true }).click();
    if (stage === 'choices') {
        await expect(page.locator('#drawer-body')).toContainText('FICT.A'); await page.getByRole('button', { name: 'Print or download', exact: true }).click();
    }
    await expect(page.locator('#drawer-body').getByRole('alert')).toContainText('Private transcript details have been cleared');
    await expect(page.locator('#drawer-body').getByRole('alert')).toBeFocused(); await expect(page.locator('#drawer-body')).not.toContainText('FICT.001');
    await expect(page.locator('#drawer-body')).not.toContainText('FICT.A'); await expect(page.locator('#drawer-body')).not.toContainText('Fictional private source'); expect(s.errors).toEqual([]);
});
for (const code of [null, 403]) test(`staff closed transcript ignores its late ${code || 'success'} without reopening the drawer`, async ({ page }) => {
    const s = await staffSetup(page), g = gate(); s.gates.record = g.promise;
    await page.getByRole('button', { name: 'View transcript', exact: true }).click(); await expect.poll(() => s.calls.length).toBe(1);
    await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeHidden(); if (code) s.faults.record = code;
    g.release(); await page.waitForLoadState('networkidle'); await expect(page.locator('#record-drawer')).toBeHidden();
    await expect(page.locator('#drawer-body')).toBeEmpty(); expect(s.errors).toEqual([]);
});
