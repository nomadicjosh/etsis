const { expect } = require('@playwright/test');
const base = require('../helpers/notification-person.cjs');
const { workspaceTool } = require('./workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
async function fixture(page, withdrawal = false, options = {}) {
    const f = await base(page), reads = [], calls = [];
    const path = withdrawal ? '/sis/admissions/withdrawal-requests/' : '/sis/admissions/follow-ups/';
    const state = { fault: null, gate: null, alter: null, rows: 21, applicationFault: null, ...options };
    function rows() {
        return Array.from({ length: state.rows }, (_, n) => withdrawal ? {
            id: id(1000 + n), application_id: id(2000 + n), given_name: 'Fictional', family_name: `Queue Applicant ${n + 1}`,
            application_status: 'submitted',
        } : { id: id(1000 - n), application_id: id(1000 - n), given_name: 'Fictional', family_name: `Queue Applicant ${n + 1}`,
            institutional_id: `APPLICANT-${n + 1}`, office: 'Admissions', assignee_name: 'Fictional reviewer',
            work_status: 'waiting', next_due_on: '2026-11-01', requests_pending: 0, casework_missing: false });
    }
    await page.route('**/sis/**', async route => {
        const req = route.request(), url = new URL(req.url()); calls.push(url.pathname);
        if (url.pathname === path) {
            reads.push(Object.fromEntries(url.searchParams));
            const after = url.searchParams.get('after'), available = rows().filter(row => !after || (withdrawal ? row.id > after : row.id < after));
            const data = { after, items: available.slice(0,20), [withdrawal ? 'next' : 'next_after']: available.length > 20 ? available[19].id : null,
                ...(!withdrawal ? { today: '2026-11-24', scope: url.searchParams.get('scope'), due: url.searchParams.get('due') === '1' } : {}) };
            if (state.alter) state.alter(data);
            const fault = state.fault, gate = state.gate; state.fault = null; state.gate = null;
            if (gate) await gate;
            return route.fulfill(fault ? { status: fault, json: { error: 'Fictional private queue diagnostic.' } } : { json: data });
        }
        const match = url.pathname.match(/^\/sis\/applications\/([^/]+)\/review\/$/);
        if (match) {
            if (state.applicationFault) { const status = state.applicationFault; state.applicationFault = null;
                return route.fulfill({ status, json: { error: 'Fictional private selected-review diagnostic.' } }); }
            const row = rows().find(row => row.application_id === match[1]);
            return route.fulfill({ json: { application: { id: { value: match[1] }, status: 'submitted', version: 0 },
                person: { id: { value: id(3000) }, givenName: row?.given_name || 'Fictional', familyName: row?.family_name || 'Changed applicant',
                    institutionalId: { value: 'APPLICANT' } }, labels: { program_code: 'FICT', program_title: 'Fictional program', term_code: '26/FA' } } });
        }
        if (url.pathname.endsWith('/withdrawal/')) return route.fulfill({ json: { application_id: url.pathname.split('/').at(-3), channel: 'staff', after: null, items: [], next: null,
            policy: { mode: 'request', revision: 0 }, application_status: 'submitted', has_pending: false, pending_id: null } });
        return route.fallback();
    });
    await page.locator('.workspace-nav-link[data-workspace="applications"]').click();
    const open = async () => workspaceTool(page, withdrawal ? 'Review applicant withdrawal requests' : 'Open admissions follow-up queue');
    await open();
    return { ...f, state, reads, calls, path, open, id };
}
module.exports = { fixture, id };
