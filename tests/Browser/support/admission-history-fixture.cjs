const base = require('../helpers/notification-person.cjs');
const { recordAction } = require('./workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
async function fixture(page, options = {}) {
    const f = await base(page), reads = [], calls = [];
    const state = { fault: null, gate: null, alter: null, total: 12, ...options };
    const source = { program_code: 'FICT', program_title: 'Fictional original program', entry_term_code: '26/FA', submission: null };
    const item = position => ({ position, kind: position === 1 ? 'observation' : position === 2 ? 'decision' : 'correction',
        status: position % 2 ? 'rejected' : 'accepted', previous_status: position % 2 ? 'accepted' : 'rejected',
        source, effective_at: position === 1 ? null : '2026-11-01T10:00:00Z', recorded_at: '2026-11-01T10:00:00Z',
        checklist: null, evidence: null, offer: null, program: null, entry: null, withdrawal_channel: null });
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData(), data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        calls.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        if (path.includes('/decision/history/')) {
            reads.push({ path, data });
            const [after, through] = data?.cursor ? data.cursor.split(':').map(Number) : [0,state.total];
            const end = Math.min(after + 10,through);
            const result = { application_id: id(1), current_version: state.total, current_status: 'accepted', through_version: through,
                history_recorded: true, earlier_history_unknown: true, submission: null,
                items: Array.from({ length: end - after }, (_, n) => item(after + n + 1)), next_cursor: end < through ? `${end}:${through}` : null };
            if (state.alter) state.alter(result);
            const fault = state.fault, gate = state.gate; state.fault = null; state.gate = null;
            if (gate) await gate;
            return route.fulfill(fault ? { status: fault, json: { error: 'Fictional private history diagnostic.' } } : { json: result });
        }
        if (path.includes('/ui/data/applications/')) return route.fulfill({ json: { items: [{ id: id(1), given_name: 'Fictional', family_name: 'Applicant', status: 'accepted' }], next_after: null } });
        if (path.endsWith(`/applications/${id(1)}/review/`)) return route.fulfill({ json: {
            application: { id: { value: id(1) }, status: 'accepted', version: 1 },
            person: { id: { value: id(2) }, givenName: 'Fictional', familyName: 'Applicant', institutionalId: { value: 'APPLICANT' } },
            labels: { program_code: 'FICT', program_title: 'Fictional current program', term_code: '26/FA' },
        } });
        return route.fallback();
    });
    await page.locator('.workspace-nav-link[data-workspace="applications"]').click();
    await page.getByRole('button', { name: 'Fictional Applicant', exact: true }).click();
    const open = () => recordAction(page, 'Application history'); await open();
    return { ...f, state, reads, calls, source, item, open, id };
}
module.exports = { fixture };
