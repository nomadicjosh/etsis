const id = n => String(n).padStart(26, '0');

async function fixture(page, kind = 'courses', options = {}) {
    const calls = [], errors = [];
    const row = { id: id(1), code: 'MATH.101', title: 'Fictional Algebra', credits_milli: 3000, active: true };
    const section = { id: id(2), code: 'MATH.101.A', course_id: row.id, course_code: row.code,
        course_title: row.title, term_code: '26/FA', capacity: 20, active: true };
    let settings = { revision: 'a'.repeat(64), mode: kind === 'courses' ? 'fixed' : 'inherit',
        ceu_milli: kind === 'courses' ? 1250 : null,
        ...(kind === 'sections' ? { course_continuing_education: { ceu_milli: 1250 },
            course_version_id: options.unbound ? null : id(3) } : {}) };
    let reject = options.reject, count = 0;
    const faults = new Map(), gates = new Map(), damage = new Map();
    if (options.openingStatus) faults.set('read', options.openingStatus);
    const fault = (phase, status) => faults.set(phase, status);
    const gate = phase => { let release, arrive; const waiting = new Promise(resolve => { release = resolve; }), requested = new Promise(resolve => { arrive = resolve; }); gates.set(phase, { waiting, arrive }); return { release, requested }; };
    let release;
    const pending = new Promise(resolve => { release = resolve; });
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        if (data && path.endsWith('/ceus/')) calls.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/')) result = {
            items: path.includes('/courses/') ? [row] : path.includes('/sections/') ? [section] : [], next_after: null,
        };
        else if (path.endsWith('/ceus/')) {
            const phase = data ? 'save' : 'read', status = faults.get(phase); faults.delete(phase);
            if (!data && options.delayed) await pending;
            if (data && reject) {
                const status = reject; reject = null;
                await route.fulfill({ status, json: { error: 'Fictional credit policy changed. Reload before saving.' } });
                return;
            }
            if (data && (!status || status === 503)) settings = { ...settings, revision: (++count).toString(16).padStart(64, '0'), mode: data.mode, ceu_milli: data.ceu_milli };
            result = structuredClone(settings);
            const held = gates.get(phase); if (held) { gates.delete(phase); held.arrive(); await held.waiting; }
            if (status) return route.fulfill({ status, json: { error: 'Fictional private CEU upstream trace.' } });
            const change = damage.get(phase); if (change) { damage.delete(phase); result = change(result); }
        } else if (path.endsWith('/publication/page/')) result = { items: [], next_cursor: null, through_version: 0 };
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="courses"]').click();
    if (kind === 'sections') await page.getByRole('link', { name: 'Sections', exact: true }).click();
    await page.getByRole('button', { name: kind === 'courses' ? row.title : section.code, exact: true }).click();
    await page.getByRole('button', { name: kind === 'courses' ? 'Course CEUs' : 'Offered CEUs', exact: true }).click();
    return { calls, errors, release, fault, gate, damage: (phase, change) => damage.set(phase, change),
        current: () => structuredClone(settings), change: fields => { settings = { ...settings, ...fields, revision: (++count).toString(16).padStart(64, '0') }; } };
}

module.exports = { fixture, id };
