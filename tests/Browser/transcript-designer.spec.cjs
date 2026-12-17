const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { workspaceTool } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
const defaults = { code: '', label: '', purpose: 'academic', paper: 'letter', copies: 'both', levels: [], active: true, default: false,
    heading: '', notes: '', footer: '', sections: ['identity', 'credentials', 'standing', 'coursework', 'totals', 'notes'],
    style: { font: 'sans', size: 11, accent: '#235b93', alignment: 'left', density: 'comfortable', margin: 15 } };
async function setup(page) {
    const state = { saved: null, reviews: [], confirmations: [], receipts: [], errors: [], loseConfirmation: false };
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const input = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/transcript-worklist/') {
            const query = new URL(route.request().url()).searchParams;
            result = { ...result, scope: query.get('scope'), status: query.get('status'),
                search: query.get('search'), after: query.get('after') || null };
        }
        else if (path === '/sis/transcript-layouts/') result = { after: null, items: state.saved ? [state.saved] : [], next: null, defaults };
        else if (path === '/sis/transcript-layouts/levels/') {
            const search = new URL(route.request().url()).searchParams;
            if (state.levelGate) await state.levelGate;
            result = { search: search.get('search'), after: search.get('after') || null,
                items: [{ id: id(50), code: 'UG', title: 'Undergraduate', active: true }], next: null };
        }
        else if (path.endsWith('/review/')) {
            state.reviews.push(input);
            const preview = await page.request.get('/fixture/transcript-design/');
            result = { proposal: { ...input, id: input.id || id(1), basis_hash: 'a'.repeat(64) }, operation_id: id(2), review_token: 'fictional-review', preview_html: await preview.text() };
        } else if (path.endsWith('/confirm/')) {
            state.confirmations.push(input);
            expect(route.request().headers()['x-csrf-token']).toBe('fictional-test-token');
            state.saved = { id: input.id, version: input.version + 1, event_id: id(3), definition: input.definition,
                history: [{ version: input.version + 1, definition: input.definition, recorded_at: '2026-11-29', reason: input.reason }] };
            if (state.loseConfirmation) return route.abort('failed');
            result = state.saved;
        } else if (path === `/sis/transcript-layouts/${id(1)}/receipt/`) {
            state.receipts.push(input);
            result = { ...state.saved, operation_id: id(2) };
        } else if (path === `/sis/transcript-layouts/${id(1)}/`) result = state.saved;
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/workspace/transcripts/');
    await workspaceTool(page, 'Transcript layouts');
    await page.getByRole('button', { name: 'Create a layout', exact: true }).click();
    return state;
}
async function fill(page) {
    await page.getByLabel('Layout code (institution- prefix)', { exact: true }).fill('institution-arts');
    await page.getByLabel('Layout name', { exact: true }).fill('Arts transcript');
    await page.getByLabel('Publication reason', { exact: true }).fill('Fictional approved branding.');
}
test('designer reviews precise settings, invalidates changes and publishes with a back-to-record flow', async ({ page }) => {
    const state = await setup(page); await fill(page);
    await page.getByRole('button', { name: 'Find academic levels', exact: true }).click();
    await page.getByRole('button', { name: 'UG · Undergraduate', exact: true }).click();
    await page.getByRole('button', { name: 'Move up: Totals', exact: true }).click();
    await page.getByRole('button', { name: 'Review layout', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Publish reviewed layout', exact: true })).toBeEnabled();
    await expect(page.locator('iframe')).toHaveAttribute('sandbox', '');
    await page.getByLabel('Additional heading', { exact: true }).fill('<script>fictional</script>');
    await expect(page.getByRole('button', { name: 'Publish reviewed layout', exact: true })).toBeDisabled();
    await expect(page.locator('iframe')).toHaveCount(0);
    await page.getByRole('button', { name: 'Review layout', exact: true }).click();
    await page.getByRole('button', { name: 'Publish reviewed layout', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Publication history', exact: true })).toBeVisible();
    expect(state.confirmations).toHaveLength(1);
    expect(state.confirmations[0].definition.sections[3]).toBe('totals');
    expect(state.confirmations[0].definition.levels[0].code).toBe('UG');
    await page.getByRole('button', { name: 'Revise layout', exact: true }).click();
    await expect(page.getByLabel('Layout code (institution- prefix)', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Publication history', exact: true })).toBeVisible();
    expect(state.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
test('a lost layout publication reply recovers its exact receipt after an independent read', async ({ page }) => {
    const state = await setup(page);
    state.loseConfirmation = true;
    await fill(page);
    await page.getByRole('button', { name: 'Review layout', exact: true }).click();
    await page.getByRole('button', { name: 'Publish reviewed layout', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Back to layouts', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Check saved layout publication', exact: true }).press('Enter');
    await expect(page.getByRole('heading', { name: 'Publication history', exact: true })).toBeVisible();
    expect(state.confirmations).toHaveLength(1);
    expect(state.receipts).toEqual([{ operation_id: id(2) }]);
    await page.getByRole('button', { name: 'Back to layouts', exact: true }).click();
    await page.getByRole('button', { name: 'Open layout', exact: true }).click();
    await page.getByLabel('Layout publication reference', { exact: true }).fill(id(2));
    await page.getByRole('button', { name: 'Check saved layout publication', exact: true }).click();
    await expect(page.getByText('Original layout publication · Version 1 · Arts transcript', { exact: true })).toBeVisible();
    expect(state.confirmations).toHaveLength(1);
    expect(state.errors).toEqual([]);
});
test('a late academic level search cannot restore choices for a retired search', async ({ page }) => {
    const state = await setup(page);
    let release;
    state.levelGate = new Promise(resolve => { release = resolve; });
    const search = page.getByLabel('Academic levels', { exact: true });
    await search.fill('UG');
    const requested = page.waitForRequest('**/sis/transcript-layouts/levels/**');
    await page.getByRole('button', { name: 'Find academic levels', exact: true }).click();
    await requested;
    await search.fill('GR');
    const returned = page.waitForResponse('**/sis/transcript-layouts/levels/**');
    release();
    await returned;
    await expect(page.getByRole('button', { name: 'UG · Undergraduate', exact: true })).toHaveCount(0);
    await expect(search).toHaveValue('GR');
    expect(state.errors).toEqual([]);
});
test('designer supports JSON import/export, keyboard section moves and 320px accessible reflow', async ({ page }) => {
    const state = await setup(page);
    const d = { ...defaults, style: { ...defaults.style }, code: 'institution-import', label: 'Imported branding' };
    await page.getByLabel('Import JSON definition', { exact: true }).setInputFiles({ name: 'fictional.json', mimeType: 'application/json', buffer: Buffer.from(JSON.stringify(d)) });
    await expect(page.getByLabel('Layout name', { exact: true })).toHaveValue('Imported branding');
    const up = page.getByRole('button', { name: 'Move up: Totals', exact: true }); await up.focus(); await up.press('Enter');
    const download = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Export JSON definition', exact: true }).click();
    expect((await download).suggestedFilename()).toBe('institution-import.json');
    await page.setViewportSize({ width: 320, height: 800 });
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.locator('#drawer-body').evaluate(el => { el.scrollTop = 0; });
    await page.screenshot({ path: '/tmp/etsis-transcript-designer/designer-320.png', fullPage: true });
    expect(state.errors).toEqual([]);
});
test('designed transcript preserves facts, copy status and accessible narrow-screen tables', async ({ page }) => {
    await page.goto('/fixture/transcript-design/');
    await expect(page.getByText('Alex Example', { exact: true })).toBeVisible();
    await expect(page.getByRole('table')).toContainText('HIST 101');
    await expect(page.getByText('Preview only. This transcript has not been prepared or issued.', { exact: true })).toBeVisible();
    await page.setViewportSize({ width: 320, height: 800 });
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => v.id)).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
});

test('owner chooses a default unofficial design and private HTML or PDF links keep their scope', async ({ page }) => {
    const student = id(81), program = id(82), errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/portal/api/**', async route => {
        const path = new URL(route.request().url()).pathname;
        let json = { items: [] };
        if (['/portal/api/me/', '/portal/api/transcript-context/'].includes(path)) json = { person: { id: id(83), given_name: 'Alex', family_name: 'Example', institutional_id: 'EXAMPLE' },
            students: [{ id: student, primary_program_id: program, entry_term_id: id(84), enrollments: [] }],
            contact: { preferred_name: 'Alex', phone: '', address: '', version: 0 }, news: [], applications: [], restrictions: [], accounts: [], transcript_requests: [], request_id: id(85) };
        else if (path === '/portal/api/programs/') json = { items: [{ id: program, code: 'ARTS-UG', title: 'Arts' }] };
        else if (path.endsWith('/transcript/')) json = { student_id: student, purpose: 'academic', items: [] };
        else if (path.endsWith('/transcript/layouts/')) json = { student_id: student, purpose: 'academic', audience: 'owner',
            pursuits: [], calculation_profiles: [], assignment_ids: [], default: 'institution-arts', items: [{ code: 'classic-letter', label: 'Classic · Letter' }, { code: 'institution-arts', label: 'Arts transcript' }] };
        await route.fulfill({ json });
    });
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: /View unofficial record/ }).click();
    await page.getByRole('button', { name: 'Print or download', exact: true }).click();
    await expect(page.getByLabel('Choose an unofficial layout')).toHaveValue('institution-arts');
    await expect(page.getByRole('link', { name: 'View printable copy', exact: true })).toHaveAttribute('href', `/portal/api/students/${student}/transcript/view/?purpose=academic&layout_code=institution-arts`);
    await expect(page.getByRole('link', { name: 'Download PDF', exact: true })).toHaveAttribute('href', /format=pdf$/);
    await page.getByLabel('Choose an unofficial layout').selectOption('classic-letter');
    await expect(page.getByRole('link', { name: 'Download PDF', exact: true })).toHaveAttribute('href', /layout_code=classic-letter&format=pdf$/);
    expect(errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
