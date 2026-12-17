const { expect } = require('@playwright/test');
const id = n => String(n).padStart(26, '0');

async function fixture(page, options = {}) {
    const calls = [], errors = [], accepted = new Map();
    let version = 0, definition = [], sequence = 50, rejected = false, interrupted = false, release, publication = null;
    const state = { failures: { ...options.failures }, damage: { ...options.damage }, gates: {}, many: false };
    const pending = new Promise(resolve => { release = resolve; });
    const levels = [{ id: id(31), code: 'UG', title: 'Undergraduate', active: true },
        { id: id(32), code: 'GR', title: 'Graduate <script>fictional</script>', active: true }];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname, raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        calls.push({ path, query: new URL(route.request().url()).search, data, csrf: route.request().headers()['x-csrf-token'] });
        let result = {}, status = 200;
        const stage = path.split('/').at(-2);
        if (state.failures[stage]) return route.fulfill({ status: state.failures[stage], json: { error: 'Fictional private policy source trace.' } });
        if (path === '/sis/transcript-worklist/') {
            const query = new URL(route.request().url()).searchParams;
            result = { scope: query.get('scope') ?? 'all', status: query.get('status') ?? 'active',
                search: query.get('search') ?? '', after: query.get('after') || null, items: [], next_after: null };
        } else if (path.startsWith('/sis/ui/data/')) result = { items: [], next_after: null };
        else if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/transcript-calculations/editor/') result = { version, publication_id: publication, definition, level_labels: levels };
        else if (path === '/sis/transcript-calculations/profile-id/') result = { id: id(++sequence) };
        else if (path === '/sis/transcript-calculations/levels/') {
            const query = new URL(route.request().url()).searchParams;
            const after = query.get('after');
            result = { search: query.get('search') ?? '', after,
                items: [levels[after ? 1 : 0]], next_after: after ? null : levels[0].id };
        } else if (path === '/sis/transcript-calculations/review/') {
            result = { ...data, before: definition, operation_id: id(++sequence), revision: 'a'.repeat(64), review_token: 'fictional-policy-review' };
        } else if (path === '/sis/transcript-calculations/confirm/') {
            if (options.denyConfirm) {
                status = 403; result = { error: 'Fictional policy authority lost.' };
            } else if (options.rejectOnce && !rejected) {
                rejected = true; version++; publication = id(++sequence);
                definition = [{ ...data.definition[0], id: id(99), code: 'OTHER', label: 'Fictional intervening publication' }];
                status = 409; result = { error: 'Fictional source change.' };
            } else if (accepted.has(data.operation_id)) {
                const old = accepted.get(data.operation_id);
                if (JSON.stringify(old.input) !== JSON.stringify(data)) {
                    status = 409; result = { error: 'Fictional changed original instruction.' };
                } else result = old.receipt;
            } else {
                version++; definition = data.definition; publication = data.operation_id;
                result = { publication_id: data.operation_id, version };
                accepted.set(data.operation_id, { input: JSON.parse(JSON.stringify(data)), receipt: result });
                if (options.interruptOnce && !interrupted) {
                    interrupted = true; status = 500; result = { error: 'Fictional interrupted reply.' };
                }
            }
        }
        state.damage[stage]?.(result, data, new URL(route.request().url()));
        result = structuredClone(result);
        if (state.gates[stage]) await state.gates[stage];
        if (options.deferReview && stage === 'review' || options.deferConfirm && stage === 'confirm') await pending;
        await route.fulfill({ status, json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="transcripts"]').click();
    await page.getByRole('button', { name: 'Transcript calculation policies', exact: true }).click();
    return { calls, errors, release, accepted, state, later: () => {
        version++; publication = id(++sequence); definition = definition.map(p => ({ ...p, repeat_gpa: 'all_eligible' }));
    } };
}

async function fill(page) {
    await page.getByRole('button', { name: 'Add calculation profile', exact: true }).click();
    await page.getByLabel('Profile code', { exact: true }).fill('FICT');
    await page.getByLabel('Profile name', { exact: true }).fill('Fictional <script>policy</script>');
    await page.getByLabel('Earned credit for repeated courses', { exact: true }).selectOption('highest_earned');
    await page.getByLabel('GPA for repeated courses', { exact: true }).selectOption('highest_grade');
    await page.getByLabel('Transfer work in GPA', { exact: true }).selectOption('exclude');
    await page.getByLabel('Ordering for latest attempts', { exact: true }).selectOption('academic_period');
    await page.getByLabel('Reason for this publication', { exact: true }).fill('Fictional reviewed institutional approval.');
}

async function review(page) {
    await page.getByRole('button', { name: 'Review calculation publication', exact: true }).click();
    await page.getByLabel('I reviewed the complete proposed policy and its changes.', { exact: true }).check();
}


module.exports = { fixture, fill, review, id };
